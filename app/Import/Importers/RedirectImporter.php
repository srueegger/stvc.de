<?php

namespace App\Import\Importers;

use App\Enums\ArticleType;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyLinkRewriter;
use App\Import\Legacy\LegacyRubrics;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\LegacyId;
use App\Models\Redirect;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use TypeError;

/**
 * 301 redirects from every old URL to the new one (ContentUrl), then rewrites
 * internal links in the imported rich text through the redirect table.
 *
 * - Items: /<bereiche.ordnername>/<rubriken.ordnername>/<praefix>_<artikelindex>.php and .stvc
 *   (artikelindex: erstellungsdatum for news, raw episodennummer for episode guides and
 *   episode pictures (Ruling K), row id otherwise, promo videos included; see the old
 *   redaktionssystem/dateinamen.inc.php). News also under /newssystem/newsanzeigen.php?id=<erstellungsdatum>,
 *   episodes also under their former folders (config stvc-import.episode_aliases).
 * - Hand-written files (source `file`): their path, .stvc twin and, for index files, their folder.
 * - ressorts/rubriken overview pages and index.stvc|php (config ressort_redirects, rubric_redirects).
 *
 * When two old records claim the same old URL, the first one wins (warning).
 * Re-runs touch only redirects whose target changed; link rewriting is idempotent.
 */
class RedirectImporter extends Importer
{
    private const OLD_EXTENSIONS = ['php', 'stvc'];

    /** The old .htaccess rules for the former episode folders accepted any extension; .html is used in old content. */
    private const ALIAS_EXTENSIONS = ['php', 'stvc', 'html'];

    /**
     * [table, source, default rubric, has rubriken_id column, index column]
     *
     * @var list<array{string, string, int|null, bool, string}>
     */
    private const ITEM_TABLES = [
        ['struktur_17', ArticleImporter::NEWS_SOURCE, 9, true, 'erstellungsdatum'],
        ['struktur_5', ArticleImporter::FOCUS_SOURCE, null, true, 'id'],
        ['struktur_6', ArticleImporter::PART_SOURCE, 6, false, 'id'],
        ['struktur_2', ReviewImporter::BOOK_SOURCE, 7, true, 'id'],
        ['struktur_4', ReviewImporter::FILM_SOURCE, 8, true, 'id'],
        ['struktur_13', ReviewImporter::GAME_SOURCE, 11, false, 'id'],
        ['struktur_11', ArchiveImporter::RECIPE_SOURCE, 13, true, 'id'],
        ['struktur_7', CharacterImporter::SOURCE, null, true, 'id'],
        ['struktur_3', EpisodeImporter::REVIEW_SOURCE, null, true, 'episodennummer'],
    ];

    /**
     * Pages whose content now lives on the episode (found by episodennummer) => file index column:
     * episode pictures are indexed by episodennummer, promo videos by row id (checked against the old files).
     */
    private const EPISODE_PAGE_TABLES = ['struktur_15' => 'episodennummer', 'struktur_14' => 'id'];

    /** Crew pictures moved into the series gallery. */
    private const SERIES_PAGE_TABLES = ['struktur_19'];

    private const REWRITE_FIELDS = [
        Article::class => ['body'],
        Episode::class => ['content', 'critique', 'verdict'],
        Character::class => ['biography_character', 'biography_actor'],
        ArchivePage::class => ['body'],
    ];

    private ImportReport $report;

    private LegacyRubrics $rubrics;

    /** @var array<int, array{path:string, prefix:string, series:?int}>|null rubriken.id => folder data */
    private ?array $folders = null;

    /** @var array<string, string> from_path => to_url claimed in this run */
    private array $claimed = [];

    /** @var array<string, array{to_url:string, status_code:int}> existing redirects by from_path */
    private array $existing = [];

    /** @var array<string, array<string, Model>> source => legacy_id => model */
    private array $targets = [];

    /** @var array<int, int> rubriken.id => bereiche_id */
    private array $rubricAreas = [];

    public function key(): string
    {
        return 'redirects';
    }

    public function searchableModels(): array
    {
        return [Article::class, Episode::class, Character::class, ArchivePage::class];
    }

    public function run(ImportReport $report): void
    {
        $this->report = $report;
        $this->rubrics = new LegacyRubrics;
        $this->folders = null;
        $this->claimed = [];
        $this->targets = [];
        $this->existing = Redirect::query()->get(['from_path', 'to_url', 'status_code'])
            ->mapWithKeys(fn (Redirect $r) => [$r->from_path => ['to_url' => $r->to_url, 'status_code' => $r->status_code]])
            ->all();

        $this->itemRedirects();
        $this->episodeRedirects();
        $this->derivedPageRedirects();
        $this->fileRedirects();
        $this->overviewRedirects();
        $this->rewriteLinks();
        $this->reportUnmatchedFiles();
    }

    private function itemRedirects(): void
    {
        foreach (self::ITEM_TABLES as $item) {
            [$table, $source, $defaultRubric, $hasRubric, $indexColumn] = $item;
            $columns = array_values(array_unique(array_filter(['id', $hasRubric ? 'rubriken_id' : null, $indexColumn])));

            foreach ($this->legacy()->table($table)->select($columns)->lazyById() as $row) {
                $ref = "{$table}:{$row->id}";
                $rubric = $hasRubric && (int) $row->rubriken_id > 0 ? (int) $row->rubriken_id : $defaultRubric;
                $index = $row->{$indexColumn};
                $model = $this->targets($source)[(string) $row->id] ?? null;

                if ($model === null) {
                    $this->report->skipped($this->key(), 'ohne_ziel');

                    continue;
                }

                if ($index === null || $index === '' || $rubric === null) {
                    $this->report->skipped($this->key(), 'ohne_index');

                    continue;
                }

                $paths = $this->itemPaths($rubric, $index);

                if ($table === 'struktur_17') {
                    $paths = [...$paths, ...$this->paths('newssystem/newsanzeigen', "?id={$index}")];
                }

                $this->redirectModel($paths, $model, $ref);
            }
        }
    }

    /**
     * Every imported episode under its episode guide rubric (first rubric with prefix
     * "episode" per series) and its former folders, by the raw legacy episodennummer.
     */
    private function episodeRedirects(): void
    {
        $guides = [];

        foreach ($this->folders() as $rubricId => $folder) {
            if (strtolower($folder['prefix']) === 'episode' && $folder['series'] !== null) {
                $guides[$folder['series']] ??= $rubricId;
            }
        }

        $aliases = config('stvc-import.episode_aliases', []);

        foreach ($this->legacy()->table('episoden')->select(['id', 'serien_id', 'episodennummer'])->lazyById() as $row) {
            $episode = $this->targets(EpisodeImporter::SOURCE)[(string) $row->id] ?? null;

            if ($episode === null || $row->episodennummer === null) {
                $this->report->skipped($this->key(), $episode === null ? 'ohne_ziel' : 'ohne_index');

                continue;
            }

            $number = (int) $row->episodennummer;
            $rubric = $guides[(int) $row->serien_id] ?? null;
            $paths = $rubric === null ? [] : $this->itemPaths($rubric, $number);

            foreach ($aliases[(int) $row->serien_id] ?? [] as $folder) {
                $paths = [...$paths, ...$this->paths("{$folder}/episode_{$number}", extensions: self::ALIAS_EXTENSIONS)];
            }

            $this->redirectModel($paths, $episode, "episoden:{$row->id}");
        }
    }

    /**
     * Old pages whose content now lives on another record: episode pictures and
     * promo videos → episode, crew pictures → series.
     */
    private function derivedPageRedirects(): void
    {
        foreach (self::EPISODE_PAGE_TABLES as $table => $indexColumn) {
            foreach ($this->legacy()->table($table)->select(['id', 'rubriken_id', 'episodennummer'])->lazyById() as $row) {
                $series = $this->rubrics->seriesForRubric((int) $row->rubriken_id);
                $episode = $series === null || $row->episodennummer === null ? null : $this->rubrics->episodeByNumber($series, (int) $row->episodennummer);

                if ($episode === null) {
                    $this->report->skipped($this->key(), 'ohne_ziel');

                    continue;
                }

                $this->redirectModel($this->itemPaths((int) $row->rubriken_id, (int) $row->{$indexColumn}), $episode, "{$table}:{$row->id}");
            }
        }

        foreach (self::SERIES_PAGE_TABLES as $table) {
            foreach ($this->legacy()->table($table)->select(['id', 'rubriken_id'])->lazyById() as $row) {
                $series = $this->rubrics->seriesForRubric((int) $row->rubriken_id);

                if ($series === null) {
                    $this->report->skipped($this->key(), 'ohne_ziel');

                    continue;
                }

                $this->redirectModel($this->itemPaths((int) $row->rubriken_id, (int) $row->id), $series, "{$table}:{$row->id}");
            }
        }
    }

    /**
     * Hand-written pages (Task 8): legacy id = path relative to public_html.
     */
    private function fileRedirects(): void
    {
        foreach ($this->targets(FileArchiveImporter::SOURCE) as $relative => $model) {
            $relative = ltrim((string) $relative, '/');
            $paths = ['/'.$relative];
            $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

            if (in_array($extension, self::OLD_EXTENSIONS, true)) {
                $paths = $this->paths(substr($relative, 0, -strlen($extension) - 1));
            }

            if (preg_match('/^index\.(php|stvc|html?)$/i', basename($relative)) && dirname($relative) !== '.') {
                $paths[] = '/'.dirname($relative);
            }

            $this->redirectModel($paths, $model, FileArchiveImporter::SOURCE.':'.$relative);
        }
    }

    private function overviewRedirects(): void
    {
        $ressorts = config('stvc-import.ressort_redirects', []);

        foreach ($ressorts as $number => $spec) {
            $this->redirectAll($this->paths('ressorts', "?ressortnummer={$number}"), $this->resolveSpec($spec, "ressort:{$number}"), "ressort:{$number}");
        }

        $this->rubricAreas = $this->legacy()->table('rubriken')->orderBy('id')->pluck('bereiche_id', 'id')
            ->map(fn (mixed $area) => (int) $area)->all();

        foreach (array_keys($this->rubricAreas) as $id) {
            $this->redirectAll($this->paths('rubriken', "?rubriknummer={$id}"), $this->resolveSpec("rubric:{$id}", "rubrik:{$id}"), "rubrik:{$id}");
        }

        $this->redirectAll($this->paths('index'), ContentUrl::overview('home'), 'index');

        foreach (config('stvc-import.path_redirects', []) as $path => $spec) {
            $this->redirectAll([$path], $this->resolveSpec($spec, "alias:{$path}"), "alias:{$path}");
        }
    }

    private function resolveSpec(string $spec, string $ref): string
    {
        [$kind, $value] = array_pad(explode(':', $spec, 2), 2, '');

        switch ($kind) {
            case 'rubric':
                // Own entry, else the target of the rubric's area (bereich), else home.
                $area = $this->rubricAreas[(int) $value] ?? null;
                $nested = config("stvc-import.rubric_redirects.{$value}")
                    ?? ($area === null ? null : config("stvc-import.ressort_redirects.{$area}"))
                    ?? 'overview:home';

                return $this->resolveSpec($nested, $ref);
            case 'ressort':
                return $this->resolveSpec(config("stvc-import.ressort_redirects.{$value}") ?? 'overview:home', $ref);
            case 'overview':
                return ContentUrl::overview($value);
            case 'magazine':
                return ContentUrl::articleType(ArticleType::from($value));
            case 'series':
                $series = Series::findByLegacy(SeriesImporter::SOURCE, (int) $value);

                if ($series !== null) {
                    return ContentUrl::for($series);
                }

                $this->report->warn($this->key(), $ref, "Serie {$value} nicht importiert, Weiterleitung auf die Serienuebersicht");

                return ContentUrl::overview('series');
            case 'archive':
                $slug = config("stvc-import.archive_sections.{$value}");
                $section = $slug === null ? null : ArchiveSection::where('slug', $slug)->first();

                if ($section !== null) {
                    return ContentUrl::for($section);
                }

                $this->report->warn($this->key(), $ref, "Archiv-Section {$value} fehlt, Weiterleitung auf die Archivuebersicht");

                return ContentUrl::overview('archive');
        }

        throw new InvalidArgumentException("Unbekanntes Weiterleitungsziel '{$spec}'.");
    }

    /**
     * Runs the imported rich text through the redirect table (saved via Eloquent,
     * so the SanitizedHtml cast applies).
     */
    private function rewriteLinks(): void
    {
        $rewriter = LegacyLinkRewriter::fromDatabase();

        foreach (self::REWRITE_FIELDS as $class => $fields) {
            foreach ($class::query()->select(['id', ...$fields])->lazyById() as $model) {
                $changes = [];

                foreach ($fields as $field) {
                    $html = $model->getAttribute($field);

                    if (is_string($html) && $html !== '' && ($new = $rewriter->rewrite($html)) !== $html) {
                        $changes[$field] = $new;
                    }
                }

                if ($changes === []) {
                    continue;
                }

                try {
                    $class::query()->findOrFail($model->getKey())->forceFill($changes)->save();
                    $this->report->updated('redirect_links');
                } catch (Throwable $e) {
                    $this->report->error('redirect_links', class_basename($class).':'.$model->getKey(), $e);
                }
            }
        }

        $this->report->metric('redirect_links', 'links_rewritten', $rewriter->rewrittenCount());
    }

    /**
     * Old item files (<praefix>_<n>.php) in public_html without redirect, one warning per folder.
     */
    private function reportUnmatchedFiles(): void
    {
        $root = config('stvc.legacy.public_html');

        if (! is_string($root) || $root === '' || ! is_dir($root)) {
            return;
        }

        $root = rtrim($root, '/');
        $missing = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);

            if (! preg_match('/^[a-z0-9-]+_\d+\.php$/i', $file->getFilename()) || preg_match('#^(media|redaktionssystem)/#', $relative)) {
                continue;
            }

            if (! isset($this->claimed[Redirect::normalizePath('/'.$relative)])) {
                $missing[dirname($relative)] = ($missing[dirname($relative)] ?? 0) + 1;
            }
        }

        ksort($missing);

        foreach ($missing as $folder => $count) {
            $this->report->warn($this->key(), "file:{$folder}", "{$count} alte Datei(en) ohne Weiterleitungsziel");
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function redirectModel(array $paths, Model $model, string $ref): void
    {
        try {
            $target = ContentUrl::for($model);
        } catch (InvalidArgumentException|TypeError $e) {
            // TypeError: a relation ContentUrl needs (series, section, ...) is missing.
            $this->report->warn($this->key(), $ref, $e instanceof TypeError ? 'Ziel ohne noetige Relation, keine Weiterleitung ('.$e->getMessage().')' : $e->getMessage());

            return;
        }

        $this->redirectAll($paths, $target, $ref);
    }

    /**
     * @param  list<string>  $paths
     */
    private function redirectAll(array $paths, string $target, string $ref): void
    {
        $conflicts = [];

        foreach (array_unique(array_map(Redirect::normalizePath(...), $paths)) as $from) {
            if (isset($this->claimed[$from])) {
                if ($this->claimed[$from] !== $target) {
                    $conflicts[] = $from;
                }

                continue;
            }

            $this->claimed[$from] = $target;
            $this->store($from, $target, $ref);
        }

        if ($conflicts !== []) {
            $this->report->warn($this->key(), $ref, 'Alte URL schon vergeben, Ziel '.$target.' verworfen: '.implode(', ', $conflicts));
        }
    }

    private function store(string $from, string $target, string $ref): void
    {
        $current = $this->existing[$from] ?? null;

        if ($current !== null && $current['to_url'] === $target && $current['status_code'] === 301) {
            $this->report->skipped($this->key(), 'unchanged');

            return;
        }

        try {
            Redirect::updateOrCreate(['from_path' => $from], ['to_url' => $target, 'status_code' => 301]);
        } catch (Throwable $e) {
            $this->report->error($this->key(), $ref, $e);

            return;
        }

        $this->existing[$from] = ['to_url' => $target, 'status_code' => 301];
        $current === null ? $this->report->created($this->key()) : $this->report->updated($this->key());
    }

    /**
     * Old item URLs of a rubric; none if the rubric has no folder or prefix.
     *
     * @return list<string>
     */
    private function itemPaths(int $rubricId, int|string $index): array
    {
        $folder = $this->folders()[$rubricId] ?? null;

        return $folder === null ? [] : $this->paths("{$folder['path']}/{$folder['prefix']}_{$index}");
    }

    /**
     * "/<base>.php<query>" and "/<base>.stvc<query>" (or the given extensions).
     *
     * @param  list<string>  $extensions
     * @return list<string>
     */
    private function paths(string $base, string $query = '', array $extensions = self::OLD_EXTENSIONS): array
    {
        return array_map(fn (string $ext) => '/'.ltrim($base, '/').".{$ext}{$query}", $extensions);
    }

    /**
     * @return array<int, array{path:string, prefix:string, series:?int}>
     */
    private function folders(): array
    {
        if ($this->folders !== null) {
            return $this->folders;
        }

        $areas = [];

        foreach ($this->legacy()->table('bereiche')->select(['id', 'ordnername'])->get() as $row) {
            $areas[(int) $row->id] = trim(rawurldecode((string) $row->ordnername), '/');
        }

        $folders = [];

        foreach ($this->legacy()->table('rubriken')->select(['id', 'bereiche_id', 'ordnername', 'dateinamepraefix', 'serien_id'])->orderBy('id')->get() as $row) {
            $folder = trim(rawurldecode((string) $row->ordnername), '/');
            $prefix = trim(rawurldecode((string) $row->dateinamepraefix));
            $area = $areas[(int) $row->bereiche_id] ?? '';

            if ($folder === '' || $prefix === '' || $area === '') {
                continue;
            }

            $folders[(int) $row->id] = [
                'path' => "{$area}/{$folder}",
                'prefix' => $prefix,
                'series' => $row->serien_id === null ? null : (int) $row->serien_id,
            ];
        }

        return $this->folders = $folders;
    }

    /**
     * Imported (not soft-deleted) models of a legacy source, by legacy id, with the
     * relations ContentUrl needs.
     *
     * @return array<string, Model>
     */
    private function targets(string $source): array
    {
        if (isset($this->targets[$source])) {
            return $this->targets[$source];
        }

        $map = [];
        $mappings = LegacyId::query()
            ->where('source', $source)
            ->with(['model' => fn (MorphTo $morph) => $morph->morphWith([
                Episode::class => ['series', 'season'],
                Character::class => ['series'],
                ArchivePage::class => ['section'],
            ])])
            ->get();

        foreach ($mappings as $mapping) {
            if ($mapping->model !== null) {
                $map[(string) $mapping->legacy_id] = $mapping->model;
            }
        }

        return $this->targets[$source] = $map;
    }
}
