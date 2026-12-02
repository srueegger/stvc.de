<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyHtmlPage;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Hand-written pages of the old website that never lived in the database
 * (files below config('stvc.legacy.public_html')). Legacy mapping: source
 * `file`, id = path relative to public_html.
 */
class FileArchiveImporter extends Importer
{
    public const SOURCE = 'file';

    private const SERIES_SOURCE = 'stvcwebsite.serien';

    /** serienguide folder => serien.id (alt) */
    private const SERIES_FOLDERS = ['tng' => 3, 'ds9' => 4, 'classic' => 2, 'farscape' => 6];

    /** @var array<string, ArchiveSection> */
    private array $sections = [];

    private ImportReport $report;

    private string $root;

    public function key(): string
    {
        return 'files';
    }

    public function searchableModels(): array
    {
        return [ArchivePage::class];
    }

    public function run(ImportReport $report): void
    {
        $this->report = $report;
        $this->sections = [];
        $root = config('stvc.legacy.public_html');

        if (! is_string($root) || $root === '' || ! is_dir($root)) {
            $report->skipped($this->key(), 'no_public_html');

            return;
        }

        $this->root = rtrim($root, '/');

        foreach ($this->files('technikcenter', '/\.php$/i') as $path) {
            $this->importPage($path, 'technikcenter');
        }

        foreach ($this->files('dossiers/jahresrueckblicke', '/\.php$/i', recursive: true) as $path) {
            $this->importPage($path, 'jahresrueckblicke');
        }

        foreach ($this->files('dossiers/jahresrueckblicke', '/\.doc$/i', recursive: true) as $path) {
            $this->attachDocument($path);
        }

        foreach ($this->files('intern', '/\.php$/i') as $path) {
            $this->importPage($path, 'stvc-geschichte');
        }

        foreach (array_keys(self::SERIES_FOLDERS) as $folder) {
            foreach ($this->files("serienguide/{$folder}/infos", '/\.php$/i') as $path) {
                $this->importSeriesInfo($path, $folder);
            }
        }

        foreach ($this->files('dossiers/newsletterarchiv', '/\.html?$/i') as $path) {
            $this->importPage($path, 'newsletter-archiv');
        }
    }

    /**
     * Relative paths of matching files below $directory, sorted naturally.
     * Navigation includes (*.inc.php) are skipped.
     *
     * @return list<string>
     */
    private function files(string $directory, string $pattern, bool $recursive = false): array
    {
        $absolute = "{$this->root}/{$directory}";

        if (! is_dir($absolute)) {
            return [];
        }

        $iterator = $recursive
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS))
            : new FilesystemIterator($absolute);

        $paths = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! preg_match($pattern, $file->getFilename())) {
                continue;
            }

            if (str_ends_with(strtolower($file->getFilename()), '.inc.php')) {
                $this->report->skipped($this->key(), 'include');

                continue;
            }

            $paths[] = substr($file->getPathname(), strlen($this->root) + 1);
        }

        natcasesort($paths);

        return array_values($paths);
    }

    private function importPage(string $path, string $sectionKey): void
    {
        $page = $this->read($path);

        if ($page === null) {
            return;
        }

        if ($sectionKey === 'technikcenter' && $this->isDatabaseDuplicate($path, $page->title())) {
            $this->report->skipped($this->key(), 'duplicate_of_database_page');

            return;
        }

        $publishedAt = $this->modifiedAt($path);

        $this->upsertByLegacy(
            ArchivePage::class,
            self::SOURCE,
            $this->legacyId($path),
            function (ArchivePage $model) use ($page, $path, $sectionKey, $publishedAt) {
                $model->fill([
                    'archive_section_id' => $this->section($sectionKey)->id,
                    'title' => $this->title($page, $path),
                    'body' => $page->contentHtml(),
                ]);

                $model->forceFill([
                    'status' => PublicationStatus::Published,
                    'published_at' => $publishedAt,
                    'created_by' => null,
                ]);
            },
        );
    }

    /**
     * Most old technikcenter files were later moved into the database (struktur_5,
     * ArchiveImporter); the newer database version wins. Files imported before stay.
     */
    private function isDatabaseDuplicate(string $path, string $title): bool
    {
        if ($title === '' || ArchivePage::findByLegacy(self::SOURCE, $this->legacyId($path)) !== null) {
            return false;
        }

        return ArchivePage::query()
            ->where('archive_section_id', $this->section('technikcenter')->id)
            ->where('title', $title)
            ->whereHas('legacyIds', fn ($query) => $query->where('source', ArchiveImporter::TECH_SOURCE))
            ->exists();
    }

    /**
     * serienguide/<folder>/infos/*.php: fills the series description while it is
     * empty (the series then carries the file mapping); other pages go to stvc-geschichte.
     */
    private function importSeriesInfo(string $path, string $folder): void
    {
        $legacyId = $this->legacyId($path);
        $series = Series::findByLegacy(self::SOURCE, $legacyId);

        if ($series === null && ArchivePage::findByLegacy(self::SOURCE, $legacyId) === null) {
            $candidate = Series::findByLegacy(self::SERIES_SOURCE, self::SERIES_FOLDERS[$folder]);

            if ($candidate === null) {
                $this->report->warn($this->key(), $this->ref($path), "Serie '{$folder}' nicht importiert, Seite landet in stvc-geschichte");
            } elseif (trim(strip_tags((string) $candidate->description)) === '') {
                $series = $candidate;
            }
        }

        if ($series === null) {
            $this->importPage($path, 'stvc-geschichte');

            return;
        }

        $page = $this->read($path);

        if ($page === null) {
            return;
        }

        try {
            $changed = DB::transaction(function () use ($series, $page, $legacyId) {
                $mapped = $series->legacyIds()->where('source', self::SOURCE)->where('legacy_id', $legacyId)->exists();
                $series->description = $page->contentHtml();
                $dirty = $series->isDirty();

                if ($dirty) {
                    $series->save();
                }

                if (! $mapped) {
                    $series->assignLegacyId(self::SOURCE, $legacyId);
                }

                return $dirty || ! $mapped;
            });
        } catch (Throwable $e) {
            $this->report->error($this->key(), $this->ref($path), $e);

            return;
        }

        $changed ? $this->report->updated($this->key()) : $this->report->skipped($this->key(), 'unchanged');
    }

    /**
     * .doc files of a year review hang as attachments at the year page (index.php) of the same folder.
     */
    private function attachDocument(string $path): void
    {
        $ref = $this->ref($path);
        $absolute = "{$this->root}/{$path}";
        $legacyPath = $this->legacyId($path);

        if (! is_file($absolute) || ! is_readable($absolute)) {
            $this->report->warn($this->key(), $ref, 'Datei nicht lesbar');

            return;
        }

        $yearPage = ArchivePage::findByLegacy(self::SOURCE, $this->legacyId(dirname($path).'/index.php'));

        if ($yearPage === null) {
            $this->report->warn($this->key(), $ref, 'keine Jahresseite (index.php) im selben Ordner');

            return;
        }

        $exists = $yearPage->getMedia('attachments')
            ->contains(fn ($media) => $media->getCustomProperty('legacy_path') === $legacyPath);

        if ($exists) {
            $this->report->skipped($this->key(), 'unchanged');

            return;
        }

        try {
            $yearPage->addMedia($absolute)
                ->preservingOriginal()
                ->withCustomProperties(['legacy_path' => $legacyPath])
                ->toMediaCollection('attachments');
        } catch (Throwable $e) {
            $this->report->error($this->key(), $ref, $e);

            return;
        }

        $this->report->updated($this->key());
    }

    private function read(string $path): ?LegacyHtmlPage
    {
        $ref = $this->ref($path);

        try {
            $page = LegacyHtmlPage::fromFile("{$this->root}/{$path}");
        } catch (Throwable $e) {
            $this->report->warn($this->key(), $ref, 'Datei nicht lesbar: '.$e->getMessage());
            $this->report->skipped($this->key(), 'unreadable');

            return null;
        }

        if (! $page->hasText()) {
            $this->report->warn($this->key(), $ref, 'ohne Inhalt, nicht importiert');
            $this->report->skipped($this->key(), 'empty');

            return null;
        }

        if ($page->removedEmails() > 0) {
            $this->report->warn($this->key(), $ref, "{$page->removedEmails()} E-Mail-Adresse(n)/mailto-Link(s) entfernt");
        }

        return $page;
    }

    /**
     * Titles taken from <title> are the same for a whole folder, so they get the
     * file name as suffix (except the folder's index page).
     */
    private function title(LegacyHtmlPage $page, string $path): string
    {
        $label = $this->fileLabel($path);
        $title = $page->title();

        if ($title === '') {
            return $label;
        }

        if ($page->titleSource() === LegacyHtmlPage::TITLE_DOCUMENT && strtolower(pathinfo($path, PATHINFO_FILENAME)) !== 'index') {
            return "{$title} – {$label}";
        }

        return $title;
    }

    /**
     * "voyager2000.php" => "Voyager 2000", "ds92000.php" => "Ds9 2000", "ausgabe1.html" => "Ausgabe 1".
     */
    private function fileLabel(string $path): string
    {
        $name = str_replace(['_', '-'], ' ', pathinfo($path, PATHINFO_FILENAME));
        $withYear = (string) preg_replace('/(?<=[a-z0-9])(?=(?:19|20)\d\d$)/i', ' ', $name);
        $name = $withYear !== $name ? $withYear : (string) preg_replace('/(?<=[a-z])(?=\d)/i', ' ', $name);

        return Str::ucfirst(trim((string) preg_replace('/\s+/', ' ', $name)));
    }

    private function modifiedAt(string $path): CarbonImmutable
    {
        $mtime = @filemtime("{$this->root}/{$path}");

        return $mtime === false
            ? CarbonImmutable::now()
            : CarbonImmutable::createFromTimestamp($mtime, config('app.timezone'));
    }

    /**
     * Relative path as stored in legacy_ids; non-UTF-8 names (old Windows-1252) are converted.
     */
    private function legacyId(string $path): string
    {
        return mb_check_encoding($path, 'UTF-8') ? $path : mb_convert_encoding($path, 'UTF-8', 'Windows-1252');
    }

    private function ref(string $path): string
    {
        return self::SOURCE.':'.$this->legacyId($path);
    }

    private function section(string $key): ArchiveSection
    {
        $slug = config('stvc-import.archive_sections')[$key] ?? $key;

        return $this->sections[$key] ??= ArchiveSection::firstOrCreate(['slug' => $slug], ['title' => Str::headline($slug)]);
    }
}
