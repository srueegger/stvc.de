<?php

namespace App\Import\Importers;

use App\Forum\ForumCounters;
use App\Forum\Legacy\LegacyForumText;
use App\Forum\Legacy\LegacyPostConverter;
use App\Import\ImportReport;
use App\Models\ForumPost;
use App\Models\ForumThread;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * stvcforum.beitraege → ForumPost (legacy id as primary key), read in blocks of 1'000 and
 * written with upsert() without Eloquent events; afterwards all counters are rebuilt.
 *
 * Only new and changed posts (legacy_hash over the source columns, the resolved author, the
 * target thread and LegacyPostConverter::VERSION) are converted and written; posts with locally_modified_at or soft-deleted stay as they are.
 * Posts of a missing thread are skipped and counted; posts of a merged thread go to its final
 * target. Posts of members who anonymized their own posts (users.forum_posts_anonymized_at)
 * arrive with author_hidden. The body is LegacyPostConverter::toHtml() (already ForumHtml::clean()ed: upsert()
 * bypasses the ForumHtmlCast).
 */
class ForumPostImporter extends Importer
{
    private const CHUNK = 1_000;

    /** Columns an import may overwrite on an existing post. */
    private const UPDATE_COLUMNS = [
        'thread_id', 'author_id', 'author_name', 'author_hidden', 'subject', 'body', 'edited_at',
        'created_at', 'updated_at', 'is_legacy', 'legacy_hash',
    ];

    public function key(): string
    {
        return 'forum_posts';
    }

    /** upsert() fires no model events: the posts reach the search index through the reindex after the run. */
    public function searchableModels(): array
    {
        return [ForumPost::class];
    }

    /**
     * Change detection: source columns, resolved author, target thread and converter version.
     */
    public static function legacyHash(object $row, int $threadId, ?int $authorId, int $converterVersion = LegacyPostConverter::VERSION): string
    {
        return sha1(json_encode([
            $threadId, $row->autor, $row->betreff, $row->beitrag, $row->zeit, $row->editieren, $authorId, $converterVersion,
        ], JSON_THROW_ON_ERROR));
    }

    public function run(ImportReport $report): void
    {
        $targets = $this->threadTargets();
        $after2019 = CarbonImmutable::create(2020, 1, 1, 0, 0, 0, config('app.timezone'))->getTimestamp();
        $state = ['unresolved' => [], 'orphans' => 0, 'after2019' => 0, 'hidden' => ForumThreadImporter::hiddenAuthors()];

        ForumStructureImporter::connection()->table('beitraege')
            ->select(['id', 'thema_id', 'autor', 'betreff', 'beitrag', 'zeit', 'editieren'])
            ->chunkById(self::CHUNK, function (Collection $rows) use ($report, $targets, $after2019, &$state) {
                $this->importChunk($report, $rows, $targets, $after2019, $state);
            });

        $report->metric($this->key(), 'verwaiste_beitraege', $state['orphans']);
        $report->metric($this->key(), 'beitraege_nach_2019', $state['after2019']);
        $this->warnUnresolvedNicknames($report, $state['unresolved'], 'Beiträge');

        ForumCounters::rebuildAll();
    }

    /**
     * Imported thread id => thread its posts belong to (finalTarget() for merged threads).
     *
     * @return array<int, int>
     */
    private function threadTargets(): array
    {
        $targets = [];

        foreach (ForumThread::withTrashed()->select(['id', 'merged_into_id'])->lazyById() as $thread) {
            $targets[$thread->id] = $thread->merged_into_id === null ? $thread->id : $thread->finalTarget()->id;
        }

        return $targets;
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @param  array<int, int>  $targets
     * @param  array{unresolved: array<string, int>, orphans: int, after2019: int, hidden: array<int, true>}  $state
     */
    private function importChunk(ImportReport $report, Collection $rows, array $targets, int $after2019, array &$state): void
    {
        $type = $this->key();
        $existing = DB::table('forum_posts')
            ->whereIn('id', $rows->pluck('id')->all())
            ->get(['id', 'legacy_hash', 'locally_modified_at', 'deleted_at'])
            ->keyBy('id');

        $upserts = [];
        $created = 0;
        $now = now()->format('Y-m-d H:i:s');

        foreach ($rows as $row) {
            $id = (int) $row->id;

            if ((int) $row->zeit >= $after2019) {
                $state['after2019']++;
            }

            $threadId = $targets[(int) $row->thema_id] ?? null;

            if ($threadId === null) {
                $state['orphans']++;
                $report->skipped($type, 'verwaist');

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

            [$authorId, $authorName] = ForumThreadImporter::author($row->autor);

            if ($authorName !== null) {
                $state['unresolved'][$authorName] = ($state['unresolved'][$authorName] ?? 0) + 1;
            }

            $hash = self::legacyHash($row, $threadId, $authorId);

            if ($current !== null && $current->legacy_hash === $hash) {
                $report->skipped($type, 'unchanged');

                continue;
            }

            try {
                $body = LegacyPostConverter::toHtml($row->beitrag);
            } catch (Throwable $e) {
                $report->error($type, "beitraege:{$id}", $e);

                continue;
            }

            $subject = LegacyForumText::decode($row->betreff);

            $upserts[] = [
                'id' => $id,
                'thread_id' => $threadId,
                'author_id' => $authorId,
                'author_name' => $authorName,
                'author_hidden' => $authorId !== null && isset($state['hidden'][$authorId]),
                'subject' => $subject === '' ? null : mb_substr($subject, 0, 255),
                'body' => $body,
                'edited_at' => ForumThreadImporter::time($row->editieren),
                'created_at' => ForumThreadImporter::time($row->zeit),
                'updated_at' => $now,
                'is_legacy' => true,
                'legacy_hash' => $hash,
            ];

            $created += $current === null ? 1 : 0;
        }

        if ($upserts === []) {
            return;
        }

        try {
            DB::table('forum_posts')->upsert($upserts, ['id'], self::UPDATE_COLUMNS);
        } catch (Throwable $e) {
            $report->error($type, 'beitraege:'.$rows->first()->id.'-'.$rows->last()->id, $e);

            return;
        }

        for ($i = 0; $i < $created; $i++) {
            $report->created($type);
        }

        for ($i = count($upserts) - $created; $i > 0; $i--) {
            $report->updated($type);
        }
    }
}
