<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyText;
use App\Models\Award;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Awards of the old community: graphics (community/graphics/awards/<key>.jpg) → Award with
 * image, and stvc.users.awards (comma separated keys, "0" = none) → award_user.
 *
 * The old site has no award names; the name is derived from the file name. Assignments of
 * accounts that are not reclaimed follow the old data exactly (also removals). A reclaimed
 * account only gets missing assignments, never loses one (the old data may be older than
 * what the member sees). Anonymized accounts and members without an imported account get
 * nothing. Warnings name the legacy id only.
 */
class AwardImporter extends Importer
{
    public const FOLDER = 'community/graphics/awards';

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif'];

    private ImportReport $report;

    public function key(): string
    {
        return 'awards';
    }

    public function run(ImportReport $report): void
    {
        $this->report = $report;

        $awards = $this->importAwards();

        if ($awards === []) {
            return;
        }

        $rows = DB::connection(MemberImporter::CONNECTION)->table('users')->select(['id', 'awards'])->lazyById();

        foreach ($rows as $row) {
            $this->assign((int) $row->id, (string) $row->awards, $awards);
        }
    }

    /**
     * @return array<string, Award> lower-case key => award
     */
    private function importAwards(): array
    {
        $root = config('stvc.legacy.public_html');
        $dir = is_string($root) && $root !== '' ? rtrim($root, '/').'/'.self::FOLDER : null;

        if ($dir === null || ! is_dir($dir)) {
            $this->report->warn($this->key(), 'awards', 'Award-Ordner fehlt, keine Awards importiert');

            return [];
        }

        $files = array_values(array_filter(scandir($dir) ?: [], fn (string $f) => is_file("{$dir}/{$f}")
            && in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::EXTENSIONS, true)));
        sort($files);

        $awards = [];

        foreach ($files as $file) {
            $key = pathinfo($file, PATHINFO_FILENAME);

            if (isset($awards[strtolower($key)])) {
                $this->report->warn($this->key(), "award:{$key}", 'Award-Grafik doppelt (nur Gross-/Kleinschreibung), ignoriert');

                continue;
            }

            try {
                $awards[strtolower($key)] = $this->importAward($key, self::FOLDER.'/'.$file, "{$dir}/{$file}");
            } catch (Throwable $e) {
                $this->report->error($this->key(), "award:{$key}", $e);
            }
        }

        return $awards;
    }

    private function importAward(string $key, string $path, string $absolute): Award
    {
        $hash = sha1_file($absolute);
        $award = Award::query()->where('key', $key)->first();
        $isNew = $award === null;
        $award ??= new Award(['key' => $key]);
        $award->name = $isNew ? self::nameFor($key) : $award->name;
        $changed = $isNew || $award->isDirty();

        if ($changed) {
            $award->save();
        }

        $current = $award->getFirstMedia('image');
        $same = $current instanceof Media
            && $current->getCustomProperty('legacy_path') === $path
            && $current->getCustomProperty('legacy_hash') === $hash;

        if (! $same) {
            $award->addMedia($absolute)
                ->preservingOriginal()
                ->withCustomProperties(['legacy_path' => $path, 'legacy_hash' => $hash])
                ->toMediaCollection('image');
        }

        match (true) {
            $isNew => $this->report->created($this->key()),
            $changed || ! $same => $this->report->updated($this->key()),
            default => $this->report->skipped($this->key(), 'unchanged'),
        };

        return $award;
    }

    /** "O_April" → "O April": the old site has no names. */
    public static function nameFor(string $key): string
    {
        $name = trim((string) preg_replace('/[_\s]+/', ' ', $key));

        return $name === '' ? $key : mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    /**
     * @param  array<string, Award>  $awards
     */
    private function assign(int $legacyId, string $raw, array $awards): void
    {
        $user = User::findByLegacy(MemberImporter::SOURCE, $legacyId);

        if ($user === null || $user->isAnonymized()) {
            return;
        }

        $wanted = $this->wanted($legacyId, $raw, $awards);

        try {
            DB::transaction(function () use ($user, $wanted) {
                $current = $user->awards()->pluck('award_id')->all();
                $claimed = $user->isClaimed();

                $missing = array_values(array_diff(array_keys($wanted), $current));
                $obsolete = $claimed ? [] : array_values(array_diff($current, array_keys($wanted)));
                $moved = $claimed ? [] : $this->moved($user, $wanted, $current);

                if ($missing === [] && $obsolete === [] && $moved === []) {
                    $this->report->skipped($this->key(), 'zuordnung_unveraendert');

                    return;
                }

                // A reclaimed account keeps its order: new awards go behind the existing ones.
                $offset = $claimed && $current !== [] ? (int) $user->awards()->max('award_user.position') + 1 : 0;

                foreach ($missing as $id) {
                    $user->awards()->attach($id, ['position' => $offset + $wanted[$id]]);
                }

                if ($obsolete !== []) {
                    $user->awards()->detach($obsolete);
                }

                foreach ($moved as $id) {
                    $user->awards()->updateExistingPivot($id, ['position' => $wanted[$id]]);
                }

                $this->report->metric($this->key(), 'zuordnungen_neu', count($missing));
                $this->report->metric($this->key(), 'zuordnungen_entfernt', count($obsolete));
                $this->report->metric($this->key(), 'mitglieder_mit_aenderung', 1);

                if ($claimed) {
                    $this->report->metric($this->key(), 'zurueckgeholte_ergaenzt', 1);
                }
            });
        } catch (Throwable $e) {
            $this->report->error($this->key(), "users:{$legacyId}", $e);
        }
    }

    /**
     * @param  array<int, int>  $wanted  award id => position
     * @param  list<int>  $current
     * @return list<int>
     */
    private function moved(User $user, array $wanted, array $current): array
    {
        $positions = DB::table('award_user')->where('user_id', $user->getKey())->pluck('position', 'award_id');

        return array_values(array_filter(
            array_intersect(array_keys($wanted), $current),
            fn (int $id) => (int) $positions[$id] !== $wanted[$id],
        ));
    }

    /**
     * Award ids of the old field in their order (duplicates once), mapped to a position.
     *
     * @param  array<string, Award>  $awards
     * @return array<int, int> award id => position
     */
    private function wanted(int $legacyId, string $raw, array $awards): array
    {
        $wanted = [];
        $unknown = 0;

        foreach (explode(',', (string) LegacyText::decode($raw)) as $token) {
            $token = trim($token);

            if ($token === '' || $token === '0') {
                continue;
            }

            $award = $awards[strtolower($token)] ?? null;

            if ($award === null) {
                $unknown++;

                continue;
            }

            $wanted[$award->getKey()] ??= count($wanted);
        }

        if ($unknown > 0) {
            $this->report->warn($this->key(), "users:{$legacyId}", "{$unknown} Award(s) ohne Grafik, nicht zugeordnet");
        }

        return $wanted;
    }
}
