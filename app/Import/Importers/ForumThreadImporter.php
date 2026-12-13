<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * stvcforum.themen → ForumThread (legacy id as primary key), upserted in batches.
 *
 * Threads without posts and threads of unknown forums are skipped. legacy_hash covers the
 * source columns and the resolved author; a thread with the same hash, locally_modified_at
 * or soft-deleted stays unchanged. Counters and merges are never written; threads of members
 * who anonymized their own posts (users.forum_posts_anonymized_at) get author_hidden.
 */
class ForumThreadImporter extends Importer
{
    private const BATCH = 500;

    /** Columns an import may overwrite on an existing thread. */
    private const UPDATE_COLUMNS = [
        'forum_id', 'title', 'description', 'author_id', 'author_name', 'author_hidden', 'is_closed', 'is_pinned',
        'points_per_post', 'views', 'created_at', 'updated_at', 'is_legacy', 'legacy_hash',
    ];

    public function key(): string
    {
        return 'forum_threads';
    }

    /** The search index holds the thread title with every post. */
    public function searchableModels(): array
    {
        return [ForumPost::class];
    }

    /**
     * A legacy unix timestamp as datetime string in the app timezone; null for empty values.
     */
    public static function time(mixed $timestamp): ?string
    {
        if ($timestamp === null || (int) $timestamp <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((int) $timestamp, config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /**
     * Decoded legacy nickname of an author and the account it resolves to.
     *
     * @return array{0: int|null, 1: string|null} [author_id, author_name]
     */
    public static function author(?string $raw): array
    {
        $name = LegacyForumText::decode($raw);

        if ($name === '') {
            return [null, null];
        }

        $user = LegacyNickname::resolve($name);

        return $user === null ? [null, $name] : [(int) $user->getKey(), null];
    }

    /**
     * Ids of the members who anonymized their own forum posts (AnonymizeOwnPosts).
     *
     * @return array<int, true>
     */
    public static function hiddenAuthors(): array
    {
        return array_fill_keys(
            User::query()->whereNotNull('forum_posts_anonymized_at')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            true,
        );
    }

    public function run(ImportReport $report): void
    {
        $type = $this->key();
        $hidden = self::hiddenAuthors();
        $legacy = ForumStructureImporter::connection();

        $withPosts = array_flip($legacy->table('beitraege')->distinct()->pluck('thema_id')->map(fn ($id) => (int) $id)->all());
        $forums = array_flip(Forum::query()->pluck('id')->all());
        $existing = DB::table('forum_threads')->get(['id', 'legacy_hash', 'locally_modified_at', 'deleted_at'])->keyBy('id');

        $batch = [];
        $unresolved = [];

        foreach ($legacy->table('themen')->lazyById() as $row) {
            $id = (int) $row->id;

            if (! isset($withPosts[$id])) {
                $report->skipped($type, 'ohne_beitraege');

                continue;
            }

            if (! isset($forums[(int) $row->forum_id])) {
                $report->skipped($type, 'forum_fehlt');

                continue;
            }

            $current = $existing->get($id);

            if ($current !== null && $current->deleted_at !== null) {
                $report->skipped($type, 'deleted');

                continue;
            }

            if ($current !== null && $current->locally_modified_at !== null) {
                $report->skipped($type, 'locally_modified');

                continue;
            }

            [$authorId, $authorName] = self::author($row->autor);

            if ($authorName !== null) {
                $unresolved[$authorName] = ($unresolved[$authorName] ?? 0) + 1;
            }

            $hash = sha1(json_encode([
                $row->forum_id, $row->titel, $row->beschreibung, $row->autor, $row->aufrufe,
                $row->punkteproeintrag, $row->erstellungszeit, $row->aktiv, $row->wichtig, $authorId,
            ], JSON_THROW_ON_ERROR));

            if ($current !== null && $current->legacy_hash === $hash) {
                $report->skipped($type, 'unchanged');

                continue;
            }

            $batch[] = ['new' => $current === null, 'row' => $this->values($row, $hash, $authorId, $authorName, $authorId !== null && isset($hidden[$authorId]))];

            if (count($batch) >= self::BATCH) {
                $this->write($report, $batch);
                $batch = [];
            }
        }

        $this->write($report, $batch);
        $this->warnUnresolvedNicknames($report, $unresolved, 'Themen');
    }

    /**
     * @return array<string, mixed>
     */
    private function values(object $row, string $hash, ?int $authorId, ?string $authorName, bool $authorHidden): array
    {
        $id = (int) $row->id;
        $title = LegacyForumText::decode($row->titel);
        $description = LegacyForumText::decode($row->beschreibung);
        $points = (int) $row->punkteproeintrag;
        $createdAt = self::time($row->erstellungszeit) ?? now()->format('Y-m-d H:i:s');

        return [
            'id' => $id,
            'forum_id' => (int) $row->forum_id,
            'title' => mb_substr($title === '' ? "Thema {$id}" : $title, 0, 255),
            'description' => $description === '' || $description === '-' ? null : $description,
            'author_id' => $authorId,
            'author_name' => $authorName,
            'author_hidden' => $authorHidden,
            'is_closed' => (int) $row->aktiv === 0,
            'is_pinned' => (int) $row->wichtig === 1,
            'points_per_post' => $points === -1 ? null : max(0, $points),
            'views' => max(0, (int) $row->aufrufe),
            'created_at' => $createdAt,
            'updated_at' => now()->format('Y-m-d H:i:s'),
            'is_legacy' => true,
            'legacy_hash' => $hash,
        ];
    }

    /**
     * @param  list<array{new: bool, row: array<string, mixed>}>  $batch
     */
    private function write(ImportReport $report, array $batch): void
    {
        if ($batch === []) {
            return;
        }

        try {
            DB::table('forum_threads')->upsert(array_column($batch, 'row'), ['id'], self::UPDATE_COLUMNS);
        } catch (Throwable $e) {
            $ids = array_column(array_column($batch, 'row'), 'id');
            $report->error($this->key(), 'themen:'.min($ids).'-'.max($ids), $e);

            return;
        }

        foreach ($batch as $item) {
            $item['new'] ? $report->created($this->key()) : $report->updated($this->key());
        }
    }
}
