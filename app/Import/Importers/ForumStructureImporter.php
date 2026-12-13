<?php

namespace App\Import\Importers;

use App\Forum\ForumAccess;
use App\Forum\ForumSlug;
use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\Forum;
use App\Models\ForumCategory;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * stvcforum.kategorien → ForumCategory and stvcforum.foren → Forum with moderators,
 * both keeping the legacy id as primary key. Report types: forum_categories and forum_structure.
 * A category with locally_modified_at (set by the backend) keeps name, description and position.
 *
 * Access from `spezial` (moderation → moderators; administration, schiffsrat → admins),
 * otherwise `exklusiv` = 1 → moderators, else all. A forum with locally_modified_at (set by
 * the backend) keeps everything the backend edits; only the counters (ForumCounters) change.
 * An existing slug is never changed. Moderator assignments arrive pending (confirmed_at null,
 * no rights) until an admin confirms them; a re-import keeps the confirmation.
 */
class ForumStructureImporter extends Importer
{
    public const CONNECTION = 'legacy_forum';

    private const CATEGORIES = 'forum_categories';

    public function key(): string
    {
        return 'forum_structure';
    }

    public static function connection(): Connection
    {
        return DB::connection(self::CONNECTION);
    }

    public function run(ImportReport $report): void
    {
        foreach (self::connection()->table('kategorien')->lazyById() as $row) {
            $this->importCategory($report, $row);
        }

        $unresolved = [];

        foreach (self::connection()->table('foren')->lazyById() as $row) {
            $this->importForum($report, $row, $unresolved);
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Foren');
    }

    private function importCategory(ImportReport $report, object $row): void
    {
        $id = (int) $row->id;

        try {
            $category = ForumCategory::query()->find($id);

            if ($category?->locally_modified_at !== null) {
                $report->skipped(self::CATEGORIES, 'locally_modified');

                return;
            }

            $isNew = $category === null;
            $category ??= (new ForumCategory)->forceFill(['id' => $id]);

            $name = LegacyForumText::decode($row->kategoriename);
            $category->forceFill([
                'name' => $name === '' ? "Kategorie {$id}" : $name,
                'position' => (int) $row->reihenfolge,
                'is_legacy' => true,
            ]);

            $changed = $isNew || $category->isDirty();

            if ($changed) {
                $category->save();
            }
        } catch (Throwable $e) {
            $report->error(self::CATEGORIES, "kategorien:{$id}", $e);

            return;
        }

        match (true) {
            $isNew => $report->created(self::CATEGORIES),
            $changed => $report->updated(self::CATEGORIES),
            default => $report->skipped(self::CATEGORIES, 'unchanged'),
        };
    }

    /**
     * @param  array<string, int>  $unresolved
     */
    private function importForum(ImportReport $report, object $row, array &$unresolved): void
    {
        $id = (int) $row->id;
        $type = $this->key();

        if (! ForumCategory::query()->whereKey((int) $row->kategorie_id)->exists()) {
            $report->skipped($type, 'kategorie_fehlt');

            return;
        }

        try {
            $status = DB::transaction(function () use ($row, $id, &$unresolved): string {
                $forum = Forum::query()->find($id);
                $isNew = $forum === null;
                $forum ??= (new Forum)->forceFill(['id' => $id]);
                $keepLocal = $forum->locally_modified_at !== null;

                $name = LegacyForumText::decode($row->titel);
                $name = $name === '' ? "Forum {$id}" : $name;

                if ($isNew) {
                    $forum->forceFill(['slug' => ForumSlug::for($name), 'is_legacy' => true]);
                }

                if (! $keepLocal) {
                    $description = LegacyForumText::decode($row->beschreibung);
                    $forum->forceFill([
                        'category_id' => (int) $row->kategorie_id,
                        'polls_allowed' => (string) $row->umfragen_erlauben === '1',
                        'is_legacy' => true,
                        'name' => $name,
                        'description' => $description === '' ? null : $description,
                        'access' => self::access($row->spezial, $row->exklusiv),
                        'position' => (int) $row->reihenfolge,
                    ]);
                }

                $changed = $isNew || $forum->isDirty();

                if ($changed) {
                    $forum->save();
                }

                if (! $keepLocal) {
                    // New rows stay pending; sync() leaves confirmed_at of existing rows alone.
                    $sync = $forum->moderators()->sync($this->moderatorIds((string) $row->moderatoren, $unresolved));
                    $changed = $changed || $sync['attached'] !== [] || $sync['detached'] !== [];
                }

                return $isNew ? 'created' : ($changed ? 'updated' : 'unchanged');
            });
        } catch (Throwable $e) {
            $report->error($type, "foren:{$id}", $e);

            return;
        }

        match ($status) {
            'created' => $report->created($type),
            'updated' => $report->updated($type),
            default => $report->skipped($type, 'unchanged'),
        };
    }

    public static function access(?string $special, ?string $exclusive): ForumAccess
    {
        return match (trim((string) $special)) {
            'moderation' => ForumAccess::Moderators,
            'administration', 'schiffsrat' => ForumAccess::Admins,
            default => (string) $exclusive === '1' ? ForumAccess::Moderators : ForumAccess::All,
        };
    }

    /**
     * Accounts of the `#nick1##nick2#` list.
     *
     * @param  array<string, int>  $unresolved
     * @return list<int>
     */
    private function moderatorIds(string $raw, array &$unresolved): array
    {
        preg_match_all('/#([^#]+)#/', $raw, $matches);
        $ids = [];

        foreach ($matches[1] as $nick) {
            $user = LegacyNickname::resolve($nick);

            if ($user === null) {
                $name = LegacyForumText::decode($nick);
                $unresolved[$name] = ($unresolved[$name] ?? 0) + 1;

                continue;
            }

            $ids[] = (int) $user->getKey();
        }

        return array_values(array_unique($ids));
    }
}
