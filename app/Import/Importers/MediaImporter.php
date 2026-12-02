<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyMediaLocator;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\LegacyId;
use App\Support\LegacyMapped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Copies the legacy images (media/<bereich>/<rubrik>/...) into the media library
 * and attaches them to the imported records (see LegacyMediaLocator):
 *
 * - "_titel" images → collection `cover` of articles (news by erstellungsdatum,
 *   everything else by row id), reviews, archive pages, characters and episodes
 *   (by the raw legacy episodennummer, Ruling K);
 * - numbered images of articles/archive pages have no gallery: they are copied to
 *   the media disk (articles|archive/<id>/<file>) and embedded in the body
 *   (replacing a legacy image placeholder, else appended);
 * - episode screenshots (struktur_15) → episode `gallery`; crew pictures (struktur_19),
 *   wallpapers (struktur_20, largest size only) and ship pictures (struktur_21) →
 *   series `gallery` with custom properties caption and category;
 * - relative content images of file-imported archive pages (Ruling W) are copied
 *   to archive/<id>/ and their src is rewritten.
 *
 * Files are copied, never moved. Re-runs are idempotent: media with the same
 * custom property legacy_path on the model and images already in the body are skipped.
 */
class MediaImporter extends Importer
{
    private const NEWS_RUBRIC = 9;

    private const FOCUS_RUBRICS = [4, 5, 11, 20];

    private const PART_RUBRIC = 6;

    private const BOOK_RUBRIC = 7;

    private const FILM_RUBRIC = 8;

    private const GAME_RUBRIC = 11;

    private const TECH_RUBRIC = 12;

    private const RECIPE_RUBRIC = 13;

    private const SHIP_RUBRICS = [26];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'gif', 'png'];

    /** Legacy image placeholders {m}n|align{.m}, {m}galerie{.m} and {media [n][align] media} (not the video tag {media}url{.media}). */
    private const LEFTOVER_PLACEHOLDER = '/\{m\}[^{}]*\{\.m\}|\{media \[[^{}]*\] media\}/i';

    /** Legacy video embeds {media}url{.media} (promo videos are not imported, Ruling Y). */
    private const VIDEO_PLACEHOLDER = '/\{media\}(.*?)\{\.media\}/is';

    private ImportReport $report;

    private LegacyMediaLocator $locator;

    private LegacyRubrics $rubrics;

    /** URL path prefix of the media disk, e.g. "/storage/". */
    private string $urlPrefix = '/storage/';

    /** @var array<int, array<int, array<int, string>>>|null rubric => artikelindex => medianummer => caption */
    private ?array $captions = null;

    public function key(): string
    {
        return 'media';
    }

    public function searchableModels(): array
    {
        return [Article::class, ArchivePage::class];
    }

    public function run(ImportReport $report): void
    {
        $this->report = $report;
        $locator = LegacyMediaLocator::fromConfig();

        if ($locator === null) {
            $report->skipped($this->key(), 'no_public_html');
        } else {
            $this->importFiles($locator);
        }

        // Needs no legacy files: also runs without public_html.
        $this->removeVideoPlaceholders(Article::class, 'articles');
        $this->removeVideoPlaceholders(ArchivePage::class, 'archive_pages');
    }

    private function importFiles(LegacyMediaLocator $locator): void
    {
        $this->locator = $locator;
        $this->rubrics = new LegacyRubrics;
        $this->captions = null;
        $this->urlPrefix = $this->diskUrlPrefix();

        $this->importArticles();
        $this->importArchivePages();
        $this->importCharacters();
        $this->importEpisodes();
        $this->importEpisodeGalleries();
        $this->importSeriesGalleries();
        $this->importFilePageImages();

        foreach ($this->locator->unclaimed() as $folder => $count) {
            $this->report->warn($this->key(), $folder, "{$count} Bilddatei(en) ohne zugehoerigen Datensatz, nicht importiert");
        }
    }

    /**
     * Runs the work of one record; an exception is reported as error of $ref and the run continues.
     */
    private function isolated(string $ref, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            $this->report->error($this->key(), $ref, $e);
        }
    }

    private function importArticles(): void
    {
        foreach ($this->legacy()->table('struktur_17')->select(['id', 'rubriken_id', 'erstellungsdatum'])->lazyById() as $row) {
            $this->isolated("struktur_17:{$row->id}", fn () => $this->recordMedia(Article::class, ArticleImporter::NEWS_SOURCE, "struktur_17:{$row->id}", $row->id, (int) ($row->rubriken_id ?: self::NEWS_RUBRIC), $row->erstellungsdatum, 'articles'));
        }

        foreach ($this->legacy()->table('struktur_5')->select(['id', 'rubriken_id'])->whereIn('rubriken_id', self::FOCUS_RUBRICS)->lazyById() as $row) {
            $this->isolated("struktur_5:{$row->id}", fn () => $this->recordMedia(Article::class, ArticleImporter::FOCUS_SOURCE, "struktur_5:{$row->id}", $row->id, (int) $row->rubriken_id, $row->id, 'articles'));
        }

        foreach ($this->legacy()->table('struktur_6')->select(['id'])->lazyById() as $row) {
            $this->isolated("struktur_6:{$row->id}", fn () => $this->recordMedia(Article::class, ArticleImporter::PART_SOURCE, "struktur_6:{$row->id}", $row->id, self::PART_RUBRIC, $row->id, 'articles'));
        }

        foreach ([
            ['struktur_2', ReviewImporter::BOOK_SOURCE, self::BOOK_RUBRIC, true],
            ['struktur_4', ReviewImporter::FILM_SOURCE, self::FILM_RUBRIC, true],
            ['struktur_13', ReviewImporter::GAME_SOURCE, self::GAME_RUBRIC, false],
        ] as [$table, $source, $rubric, $hasRubricColumn]) {
            $columns = $hasRubricColumn ? ['id', 'rubriken_id'] : ['id'];

            foreach ($this->legacy()->table($table)->select($columns)->lazyById() as $row) {
                $rowRubric = $hasRubricColumn && (int) $row->rubriken_id > 0 ? (int) $row->rubriken_id : $rubric;
                $this->isolated("{$table}:{$row->id}", fn () => $this->recordMedia(Article::class, $source, "{$table}:{$row->id}", $row->id, $rowRubric, $row->id, 'articles'));
            }
        }
    }

    private function importArchivePages(): void
    {
        foreach ($this->legacy()->table('struktur_5')->select(['id'])->where('rubriken_id', self::TECH_RUBRIC)->lazyById() as $row) {
            $this->isolated("struktur_5:{$row->id}", fn () => $this->recordMedia(ArchivePage::class, ArchiveImporter::TECH_SOURCE, "struktur_5:{$row->id}", $row->id, self::TECH_RUBRIC, $row->id, 'archive'));
        }

        foreach ($this->legacy()->table('struktur_11')->select(['id', 'rubriken_id'])->lazyById() as $row) {
            $this->isolated("struktur_11:{$row->id}", fn () => $this->recordMedia(ArchivePage::class, ArchiveImporter::RECIPE_SOURCE, "struktur_11:{$row->id}", $row->id, (int) ($row->rubriken_id ?: self::RECIPE_RUBRIC), $row->id, 'archive'));
        }
    }

    private function importCharacters(): void
    {
        foreach ($this->legacy()->table('struktur_7')->select(['id', 'rubriken_id'])->lazyById() as $row) {
            $this->isolated("struktur_7:{$row->id}", fn () => $this->recordMedia(Character::class, CharacterImporter::SOURCE, "struktur_7:{$row->id}", $row->id, (int) $row->rubriken_id, $row->id, null));
        }
    }

    /**
     * Episode covers live in the episode guide rubric of the series, indexed by the
     * raw legacy episodennummer. Duplicate numbers of a series: first id wins (as in LegacyRubrics).
     */
    private function importEpisodes(): void
    {
        $guideRubrics = [];

        foreach ($this->legacy()->table('rubriken')->select(['id', 'serien_id'])->where('dateinamepraefix', 'episode')->whereNotNull('serien_id')->orderBy('id')->get() as $row) {
            $guideRubrics[(int) $row->serien_id] ??= (int) $row->id;
        }

        $seen = [];

        foreach ($this->legacy()->table('episoden')->select(['id', 'serien_id', 'episodennummer'])->lazyById() as $row) {
            $rubric = $guideRubrics[(int) $row->serien_id] ?? null;

            if ($rubric === null || $row->episodennummer === null) {
                $this->report->skipped($this->key(), 'ohne_rubrik');

                continue;
            }

            $number = (int) $row->episodennummer;

            if (isset($seen[$rubric][$number])) {
                $this->report->skipped($this->key(), 'doppelte_episodennummer');

                continue;
            }

            $seen[$rubric][$number] = true;
            $this->isolated("episoden:{$row->id}", fn () => $this->recordMedia(Episode::class, EpisodeImporter::SOURCE, "episoden:{$row->id}", $row->id, $rubric, $number, null));
        }
    }

    private function importEpisodeGalleries(): void
    {
        foreach ($this->legacy()->table('struktur_15')->select(['id', 'rubriken_id', 'episodennummer'])->lazyById() as $row) {
            $ref = "struktur_15:{$row->id}";
            $rubric = (int) $row->rubriken_id;
            $images = $row->episodennummer === null ? [] : $this->locator->gallery($rubric, (int) $row->episodennummer);

            if ($images === []) {
                $this->report->skipped($this->key(), 'ohne_bilder');

                continue;
            }

            $series = $this->rubrics->seriesForRubric($rubric);
            $episode = $series === null ? null : $this->rubrics->episodeByNumber($series, (int) $row->episodennummer);

            if ($episode === null) {
                $this->report->warn($this->key(), $ref, "Episode {$row->episodennummer} nicht gefunden, ".count($images).' Bild(er) nicht importiert');

                continue;
            }

            $this->isolated($ref, function () use ($images, $episode, $ref) {
                foreach ($images as $path) {
                    $this->attach($episode, 'gallery', $path, $ref);
                }
            });
        }
    }

    private function importSeriesGalleries(): void
    {
        $sources = [
            'crew' => $this->legacy()->table('struktur_19')->select(['id', 'rubriken_id', 'bezeichnung'])->orderBy('reihenfolge')->orderBy('id')->cursor(),
            'wallpaper' => $this->legacy()->table('struktur_20')->select(['id', 'rubriken_id', 'bezeichnung'])->lazyById(),
            'ship' => $this->legacy()->table('struktur_21')->select(['id', 'rubriken_id', 'bezeichnung'])->whereIn('rubriken_id', self::SHIP_RUBRICS)->lazyById(),
        ];
        $tables = ['crew' => 'struktur_19', 'wallpaper' => 'struktur_20', 'ship' => 'struktur_21'];

        foreach ($sources as $category => $rows) {
            foreach ($rows as $row) {
                $ref = "{$tables[$category]}:{$row->id}";
                $rubric = (int) $row->rubriken_id;
                $images = $this->locator->gallery($rubric, $row->id);

                if ($category === 'wallpaper') {
                    $images = $this->largest($images);
                }

                if ($images === []) {
                    $this->report->skipped($this->key(), 'ohne_bilder');

                    continue;
                }

                $series = $this->rubrics->seriesForRubric($rubric);

                if ($series === null) {
                    $this->report->warn($this->key(), $ref, "Rubrik {$rubric} ohne Serie, ".count($images).' Bild(er) nicht importiert');

                    continue;
                }

                $caption = LegacyText::plain($row->bezeichnung);
                $this->warnRemovedEmails($this->report, $ref);

                $this->isolated($ref, function () use ($images, $series, $ref, $caption, $category) {
                    foreach ($images as $path) {
                        $this->attach($series, 'gallery', $path, $ref, ['caption' => $caption, 'category' => $category]);
                    }
                });
            }
        }
    }

    /**
     * Content images of file-imported archive pages (legacy source "file:<path>"),
     * resolved relative to the page's legacy file.
     */
    private function importFilePageImages(): void
    {
        $mappings = LegacyId::query()
            ->where('source', FileArchiveImporter::SOURCE)
            ->where('model_type', (new ArchivePage)->getMorphClass())
            ->lazyById();

        foreach ($mappings as $mapping) {
            $this->isolated(FileArchiveImporter::SOURCE.':'.$mapping->legacy_id, function () use ($mapping) {
                $page = ArchivePage::query()->find($mapping->model_id);

                if ($page !== null && str_contains(strtolower((string) $page->body), '<img')) {
                    $this->rewriteContentImages($page, (string) $mapping->legacy_id);
                }
            });
        }
    }

    /**
     * Cover and numbered images of one legacy record.
     *
     * @param  class-string<Model&HasMedia&LegacyMapped>  $modelClass
     * @param  string|null  $bodyFolder  disk folder for numbered images embedded in the body; null = gallery
     */
    private function recordMedia(string $modelClass, string $source, string $ref, int|string $legacyId, int $rubric, int|string|null $index, ?string $bodyFolder): void
    {
        if ($index === null || $index === '') {
            $this->report->skipped($this->key(), 'ohne_index');

            return;
        }

        $cover = $this->locator->cover($rubric, $index);
        $images = $this->locator->gallery($rubric, $index);
        $captions = $this->captionsFor($rubric, (int) $index);
        $missing = array_filter(array_keys($captions), fn (int $n) => $n === 0 ? $cover === null : ! isset($images[$n]));

        $model = $modelClass::findByLegacy($source, $legacyId);
        $hasPlaceholder = $bodyFolder !== null && $model !== null && preg_match(self::LEFTOVER_PLACEHOLDER, (string) $model->getAttribute('body')) === 1;

        if ($cover === null && $images === [] && $missing === [] && ! $hasPlaceholder) {
            $this->report->skipped($this->key(), 'ohne_bilder');

            return;
        }

        if ($model === null) {
            $this->report->warn($this->key(), $ref, 'Datensatz nicht importiert, Bilder nicht uebernommen');

            return;
        }

        foreach ($missing as $number) {
            $this->report->warn($this->key(), $ref, 'Datei fehlt: '.$this->locator->expectedPath($rubric, $index, $number === 0 ? 'titel' : (string) $number));
        }

        if ($cover !== null) {
            $this->attach($model, 'cover', $cover, $ref, ['caption' => $captions[0] ?? null]);
        }

        if ($bodyFolder === null) {
            foreach ($images as $path) {
                $this->attach($model, 'gallery', $path, $ref);
            }
        } else {
            /** @var Article|ArchivePage $model */
            $this->embedImages($model, $bodyFolder, $images, $captions, $ref);
        }
    }

    /**
     * Adds a legacy file to a media collection unless the model already has
     * a medium with the same legacy_path.
     *
     * @param  array<string, string|null>  $properties
     */
    private function attach(Model&HasMedia $model, string $collection, string $path, string $ref, array $properties = []): void
    {
        $exists = Media::query()
            ->where('model_type', $model->getMorphClass())
            ->where('model_id', $model->getKey())
            ->where('custom_properties->legacy_path', $path)
            ->exists();

        if ($exists) {
            $this->report->skipped($this->key(), 'unchanged');

            return;
        }

        $properties = array_filter($properties, fn (?string $value) => $value !== null && $value !== '');

        try {
            $model->addMedia($this->locator->absolute($path))
                ->preservingOriginal()
                ->withCustomProperties(['legacy_path' => $path] + $properties)
                ->toMediaCollection($collection);
        } catch (Throwable $e) {
            $this->report->warn($this->key(), $ref, "Datei nicht importiert: {$path} (".$e->getMessage().')');

            return;
        }

        $this->warnThumbnail($path, $ref);
        $this->report->created($this->key());
    }

    /**
     * Numbered images of a model without gallery: copied to <folder>/<id>/ on the media
     * disk and embedded in the body as <img> with relative URL. A legacy placeholder
     * {m}n|align{.m} or {media [n][align] media} is replaced in place, otherwise the image is appended. Remaining
     * placeholders (missing files, {m}galerie{.m}) are removed like the old site did.
     *
     * @param  array<int, string>  $images
     * @param  array<int, string>  $captions
     */
    private function embedImages(Article|ArchivePage $model, string $folder, array $images, array $captions, string $ref): void
    {
        $original = (string) $model->body;
        $body = $original;

        foreach ($images as $number => $path) {
            $target = "{$folder}/{$model->getKey()}/".$this->targetName($path);
            $copied = ! Storage::disk(config('media-library.disk_name'))->exists($target);
            $url = $this->copyToDisk($path, $target, $ref);

            if ($url === null) {
                continue;
            }

            if (str_contains($body, 'src="'.e($url).'"')) {
                $this->report->skipped($this->key(), 'unchanged');

                continue;
            }

            $image = '<img src="'.e($url).'" alt="'.e($captions[$number] ?? $model->title).'">';
            $placeholder = '/\{m\}'.$number.'(?:\|[^{}]*)?\{\.m\}|\{media \['.$number.'\](?:\[[^\]{}]*\])* media\}/i';

            $body = preg_match($placeholder, $body)
                ? (string) preg_replace($placeholder, $image, $body, 1)
                : $body.'<p>'.$image.'</p>';

            // A file already on the disk is only embedded again (body reset by a re-run of its importer).
            if ($copied) {
                $this->warnThumbnail($path, $ref);
                $this->report->created($this->key());
            } else {
                $this->report->updated($this->key());
            }
        }

        $body = (string) preg_replace(self::LEFTOVER_PLACEHOLDER, '', $body);

        if ($body !== $original) {
            $model->body = $body;
            $model->save();
        }
    }

    private function rewriteContentImages(ArchivePage $page, string $legacyPath): void
    {
        $ref = FileArchiveImporter::SOURCE.':'.$legacyPath;
        $original = (string) $page->body;

        $body = (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $tag) use ($page, $legacyPath, $ref): string {
            if (! preg_match('/\ssrc="([^"]*)"/i', $tag[0], $src)) {
                return $tag[0];
            }

            $value = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5);

            if (preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $value) || str_starts_with($value, $this->urlPrefix)) {
                return $tag[0];
            }

            $path = $this->resolve(dirname($legacyPath), rawurldecode($value));

            if ($path === null || ! is_file($this->locator->absolute($path))) {
                $this->report->warn($this->key(), $ref, 'Datei fehlt: '.($path ?? $value));

                return '';
            }

            if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true)) {
                $this->report->warn($this->key(), $ref, "Bildformat nicht unterstuetzt, entfernt: {$path}");

                return '';
            }

            $url = $this->copyToDisk($path, "archive/{$page->getKey()}/".$this->targetName($path), $ref);

            if ($url === null) {
                return '';
            }

            $this->report->created($this->key());

            return str_replace($src[0], ' src="'.e($url).'"', $tag[0]);
        }, $original);

        if ($body !== $original) {
            $page->body = $body;
            $page->save();
        }
    }

    /**
     * Copies a legacy file to the media disk (once) and returns its relative URL.
     */
    private function copyToDisk(string $path, string $target, string $ref): ?string
    {
        $disk = Storage::disk(config('media-library.disk_name'));

        if (! $disk->exists($target)) {
            $stream = @fopen($this->locator->absolute($path), 'rb');

            if ($stream === false) {
                $this->report->warn($this->key(), $ref, "Datei nicht lesbar: {$path}");

                return null;
            }

            try {
                $disk->writeStream($target, $stream);
            } catch (Throwable $e) {
                $this->report->warn($this->key(), $ref, "Datei nicht kopiert: {$path} (".$e->getMessage().')');

                return null;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $urlPath = parse_url($disk->url($target), PHP_URL_PATH);

        return '/'.ltrim(is_string($urlPath) ? $urlPath : $target, '/');
    }

    /**
     * Resolves a relative src against the page folder; null if it leaves public_html.
     */
    private function resolve(string $directory, string $src): ?string
    {
        $src = (string) preg_replace('/[?#].*$/', '', $src);
        $base = str_starts_with($src, '/') || $directory === '.' ? [] : explode('/', $directory);
        $segments = $base;

        foreach (explode('/', $src) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments === []) {
                    return null;
                }

                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return $segments === [] ? null : implode('/', $segments);
    }

    /**
     * Unique, URL-safe target file name per legacy path: "<safe name>-<hash>.<ext>",
     * so a/1.jpg and b/1.jpg (or "bild eins" and "bild-eins") never share a file.
     */
    private function targetName(string $path): string
    {
        $name = basename($path);
        $name = mb_check_encoding($name, 'UTF-8') ? $name : mb_convert_encoding($name, 'UTF-8', 'Windows-1252');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $stem = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($name, PATHINFO_FILENAME)), '-') ?: 'bild';

        return $stem.'-'.substr(hash('sha256', $path), 0, 8).($extension === '' ? '' : '.'.$extension);
    }

    private function warnThumbnail(string $path, string $ref): void
    {
        if (LegacyMediaLocator::isThumbnail($path)) {
            $this->report->warn($this->key(), $ref, "nur Vorschaubild vorhanden: {$path}");
        }
    }

    /**
     * URL path of the media disk root (e.g. "/storage/"); images below it are already rewritten.
     */
    private function diskUrlPrefix(): string
    {
        $path = parse_url(Storage::disk(config('media-library.disk_name'))->url('x'), PHP_URL_PATH);

        return is_string($path) && str_ends_with($path, 'x') ? substr($path, 0, -1) : '/storage/';
    }

    /**
     * Removes legacy video embeds {media}url{.media} from all bodies, one warning per occurrence.
     *
     * @param  class-string<Article|ArchivePage>  $modelClass
     */
    private function removeVideoPlaceholders(string $modelClass, string $refPrefix): void
    {
        foreach ($modelClass::query()->where('body', 'like', '%{media}%')->lazyById() as $model) {
            $ref = "{$refPrefix}:{$model->getKey()}";

            $this->isolated($ref, function () use ($model, $ref) {
                $original = (string) $model->body;
                $body = (string) preg_replace_callback(self::VIDEO_PLACEHOLDER, function (array $match) use ($ref): string {
                    $target = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5));
                    $this->report->warn($this->key(), $ref, 'Video-Platzhalter entfernt (Videos werden nicht importiert): '.mb_substr($target, 0, 200));

                    return '';
                }, $original);

                if ($body !== $original) {
                    $model->body = $body;
                    $model->save();
                }
            });
        }
    }

    /**
     * Wallpapers come in several sizes of the same picture; only the largest is kept.
     *
     * @param  array<int, string>  $images
     * @return array<int, string>
     */
    private function largest(array $images): array
    {
        $best = null;
        $bestArea = -1;

        foreach ($images as $number => $path) {
            $size = @getimagesize($this->locator->absolute($path));
            $area = $size === false ? 0 : $size[0] * $size[1];

            if ($area > $bestArea) {
                [$best, $bestArea] = [$number, $area];
            }
        }

        return $best === null ? [] : [$best => $images[$best]];
    }

    /**
     * Legacy media captions (mediakommentare), number 0 = cover.
     *
     * @return array<int, string>
     */
    private function captionsFor(int $rubric, int $index): array
    {
        if ($this->captions === null) {
            $this->captions = [];

            $columns = ['id', 'rubriken_id', 'artikelindex', 'medianummer', 'kommentar'];

            foreach ($this->legacy()->table('mediakommentare')->select($columns)->orderBy('id')->cursor() as $row) {
                $caption = LegacyText::plain($row->kommentar);
                $this->warnRemovedEmails($this->report, "mediakommentare:{$row->id}");

                if ($caption !== null && trim($caption) !== '' && $row->artikelindex !== null && $row->medianummer !== null) {
                    $this->captions[(int) $row->rubriken_id][(int) $row->artikelindex][(int) $row->medianummer] = trim($caption);
                }
            }
        }

        return $this->captions[$rubric][$index] ?? [];
    }
}
