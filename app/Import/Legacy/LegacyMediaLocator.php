<?php

namespace App\Import\Legacy;

use Illuminate\Support\Facades\DB;

/**
 * Finds the image files of a legacy record in the old media folders
 * (see redaktionssystem/dateinamen.inc.php of the old site):
 *
 *   media/<bereiche.ordnername>/<rubriken.ordnername>/<praefix>_<index>_titel.<ext>   cover
 *   media/<bereiche.ordnername>/<rubriken.ordnername>/<praefix>_<index>_<n>.<ext>     numbered images
 *
 * The index is the legacy "artikelindex" (row id, erstellungsdatum for news,
 * episodennummer for episodes). Thumbnails in vorschaubilder/ are only used when
 * the original is missing. Directory listings are read once per folder.
 */
class LegacyMediaLocator
{
    private const FILE_PATTERN = '/^(.+)_(\d+)_(titel|\d+)\.(jpe?g|gif|png)$/i';

    private const THUMBNAIL_FOLDER = 'vorschaubilder';

    /** Preferred extension when the same slot exists more than once. */
    private const EXTENSION_ORDER = ['jpg', 'jpeg', 'png', 'gif'];

    /** @var array<int, array{dir:string, prefix:string}>|null */
    private ?array $rubrics = null;

    /** @var array<string, array<string, array<string, string>>> dir => "prefix_index" => slot => file name */
    private array $listings = [];

    /** @var array<string, array<string, true>> dir => claimed file names */
    private array $claimed = [];

    public function __construct(private readonly string $root) {}

    /**
     * Locator for config('stvc.legacy.public_html'), or null if that folder is missing.
     */
    public static function fromConfig(): ?self
    {
        $root = config('stvc.legacy.public_html');

        return is_string($root) && $root !== '' && is_dir($root) ? new self(rtrim($root, '/')) : null;
    }

    /**
     * Path (relative to public_html) of the cover image, thumbnail as fallback.
     */
    public function cover(int $rubricId, string|int $index): ?string
    {
        return $this->slots($rubricId, $index)['titel'] ?? null;
    }

    /**
     * Numbered images ("_1", "_2", ...) sorted by number; thumbnails fill gaps.
     *
     * @return array<int, string> number => path relative to public_html
     */
    public function gallery(int $rubricId, string|int $index): array
    {
        $images = [];

        foreach ($this->slots($rubricId, $index) as $slot => $path) {
            if ($slot !== 'titel') {
                $images[(int) $slot] = $path;
            }
        }

        ksort($images);

        return $images;
    }

    /**
     * Expected original path of a slot ("titel" or a number) as .jpg, for messages.
     */
    public function expectedPath(int $rubricId, string|int $index, string $slot): string
    {
        $rubric = $this->rubric($rubricId);

        return $rubric === null
            ? "rubrik {$rubricId}: {$index}_{$slot}"
            : "{$rubric['dir']}/{$rubric['prefix']}_{$index}_{$slot}.jpg";
    }

    public static function isThumbnail(string $path): bool
    {
        return str_contains($path, '/'.self::THUMBNAIL_FOLDER.'/');
    }

    public function absolute(string $relative): string
    {
        return $this->root.'/'.ltrim($relative, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Image files of the folders read so far that no record asked for.
     *
     * @return array<string, int> folder => count
     */
    public function unclaimed(): array
    {
        $result = [];

        foreach ($this->listings as $dir => $groups) {
            if (self::isThumbnail($dir.'/')) {
                continue;
            }

            $count = 0;

            foreach ($groups as $slots) {
                foreach ($slots as $file) {
                    $count += isset($this->claimed[$dir][$file]) ? 0 : 1;
                }
            }

            if ($count > 0) {
                $result[$dir] = $count;
            }
        }

        return $result;
    }

    /**
     * @return array<string, string> slot ("titel" or number) => relative path
     */
    private function slots(int $rubricId, string|int $index): array
    {
        $rubric = $this->rubric($rubricId);

        if ($rubric === null) {
            return [];
        }

        $key = strtolower($rubric['prefix']).'_'.$index;
        $dir = $rubric['dir'];
        $thumbDir = $dir.'/'.self::THUMBNAIL_FOLDER;
        $slots = [];

        foreach ($this->listing($thumbDir)[$key] ?? [] as $slot => $file) {
            $slots[$slot] = "{$thumbDir}/{$file}";
        }

        foreach ($this->listing($dir)[$key] ?? [] as $slot => $file) {
            $slots[$slot] = "{$dir}/{$file}";
            $this->claimed[$dir][$file] = true;
        }

        return $slots;
    }

    /**
     * @return array<string, array<string, string>> "prefix_index" => slot => file name
     */
    private function listing(string $dir): array
    {
        if (array_key_exists($dir, $this->listings)) {
            return $this->listings[$dir];
        }

        $groups = [];
        $absolute = $this->absolute($dir);
        $files = is_dir($absolute) ? (scandir($absolute) ?: []) : [];

        foreach ($files as $file) {
            if (! preg_match(self::FILE_PATTERN, $file, $m) || ! is_file("{$absolute}/{$file}")) {
                continue;
            }

            $key = strtolower($m[1]).'_'.$m[2];
            $slot = strtolower($m[3]);
            $current = $groups[$key][$slot] ?? null;

            if ($current === null || $this->extensionRank($file) < $this->extensionRank($current)) {
                $groups[$key][$slot] = $file;
            }
        }

        return $this->listings[$dir] = $groups;
    }

    private function extensionRank(string $file): int
    {
        $rank = array_search(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSION_ORDER, true);

        return $rank === false ? PHP_INT_MAX : $rank;
    }

    /**
     * @return array{dir:string, prefix:string}|null
     */
    private function rubric(int $rubricId): ?array
    {
        $this->rubrics ??= $this->loadRubrics();

        return $this->rubrics[$rubricId] ?? null;
    }

    /**
     * @return array<int, array{dir:string, prefix:string}>
     */
    private function loadRubrics(): array
    {
        $areas = [];

        foreach (DB::connection('legacy')->table('bereiche')->select(['id', 'ordnername'])->get() as $row) {
            $areas[(int) $row->id] = trim(rawurldecode((string) $row->ordnername), '/');
        }

        $rubrics = [];

        foreach (DB::connection('legacy')->table('rubriken')->select(['id', 'bereiche_id', 'ordnername', 'dateinamepraefix'])->get() as $row) {
            $folder = trim(rawurldecode((string) $row->ordnername), '/');
            $prefix = trim(rawurldecode((string) $row->dateinamepraefix));
            $area = $areas[(int) $row->bereiche_id] ?? '';

            if ($folder === '' || $prefix === '' || $area === '') {
                continue;
            }

            $rubrics[(int) $row->id] = ['dir' => "media/{$area}/{$folder}", 'prefix' => $prefix];
        }

        return $rubrics;
    }
}
