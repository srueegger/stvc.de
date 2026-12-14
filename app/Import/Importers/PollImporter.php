<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\ForumThread;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\PollOption;
use App\Models\PollVote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * stvcumfragen.umfragen (+ optionen, abstimmungen, kommentare) → Poll with options, votes and comments.
 *
 * legacy_ids: legacy poll id. A poll with forum_thema_id of an existing thread is a forum poll
 * (closes_at = created + 7 days, all long over); without thread it becomes a community poll (warning
 * when a thread id was given). Options are matched by position (legacy id order), votes by member or
 * voter name and comments by author, time and text; the import only creates what is missing and
 * never deletes, so local votes and comments stay. A soft-deleted poll is left alone, so are its
 * soft-deleted comments (not restored). Counters are recounted from the votes in the database, never
 * taken from the legacy counters. Votes of an option of another poll and further votes of the same
 * member are skipped and counted. Threads with umfrageoptionen > 0 but no poll row get no poll; they
 * are counted and named (ids only). Imports never book points.
 */
class PollImporter extends Importer
{
    public const SOURCE = 'stvcumfragen.umfragen';

    public const CONNECTION = 'legacy_polls';

    /** Deterministic stand-in for a missing legacy time, so reruns stay unchanged. */
    private const FALLBACK_TIME = '2000-01-01 00:00:00';

    public function key(): string
    {
        return 'polls';
    }

    public function run(ImportReport $report): void
    {
        $legacy = DB::connection(self::CONNECTION);
        $unresolved = [];
        $threadIds = [];

        foreach ($legacy->table('umfragen')->lazyById() as $row) {
            if ((int) $row->forum_thema_id > 0) {
                $threadIds[(int) $row->forum_thema_id] = true;
            }

            $this->importPoll($report, $row, $unresolved);
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Stimmen, Kommentare und Umfragen');
        $this->reportThreadsWithoutPoll($report, $threadIds);
    }

    /**
     * @param  array<string, int>  $unresolved
     */
    private function importPoll(ImportReport $report, object $row, array &$unresolved): void
    {
        $legacy = DB::connection(self::CONNECTION);
        $created = ForumThreadImporter::time($row->zeit) ?? self::FALLBACK_TIME;
        $author = LegacyNickname::resolve((string) $row->nickname);
        $authorName = $author === null ? (LegacyForumText::decode($row->nickname) ?: null) : null;

        if ($author === null && $authorName !== null) {
            $unresolved[$authorName] = ($unresolved[$authorName] ?? 0) + 1;
        }

        $options = $legacy->table('optionen')->where('umfrage_id', $row->id)->orderBy('id')->get();
        $votes = $legacy->table('abstimmungen')->where('umfrage_id', $row->id)->orderBy('id')->get();
        $comments = $legacy->table('kommentare')->where('umfrage_id', $row->id)->orderBy('id')->get();

        $this->upsertByLegacy(Poll::class, self::SOURCE, $row->id, function (Poll $poll) use ($report, $row, $created, $author, $authorName) {
            $threadId = $this->threadFor($report, $row, $poll);

            $poll->forceFill([
                'thread_id' => $threadId,
                'user_id' => $author?->id,
                'author_name' => $authorName,
                'title' => mb_substr(LegacyForumText::decode($row->titel), 0, 255),
                'voters_public' => (int) $row->offenlegung === 1,
                'closes_at' => $threadId === null ? null : date('Y-m-d H:i:s', strtotime($created) + 7 * 86400),
                'is_legacy' => true,
                'created_at' => $created,
                'updated_at' => $created,
            ]);
        }, function (Poll $poll) use ($report, $options, $votes, $comments, &$unresolved): bool {
            $changed = $this->syncOptions($poll, $options);
            $changed = $this->syncVotes($report, $poll, $options, $votes, $unresolved) || $changed;
            $changed = $this->syncComments($poll, $comments, $unresolved) || $changed;

            return $this->recount($poll) || $changed;
        });
    }

    /**
     * Thread id of a forum poll, or null for a community poll (thread missing or taken by another poll).
     */
    private function threadFor(ImportReport $report, object $row, Poll $poll): ?int
    {
        $threadId = (int) $row->forum_thema_id;

        if ($threadId <= 0) {
            return null;
        }

        if (! ForumThread::withTrashed()->whereKey($threadId)->exists()) {
            $report->warn($this->key(), "umfragen:{$row->id}", "Thema {$threadId} fehlt, als Community-Umfrage importiert");

            return null;
        }

        $taken = Poll::withTrashed()->where('thread_id', $threadId)->where('id', '!=', $poll->id ?? 0)->exists();

        if ($taken) {
            $report->warn($this->key(), "umfragen:{$row->id}", "Thema {$threadId} hat schon eine Umfrage, als Community-Umfrage importiert");

            return null;
        }

        return $threadId;
    }

    /**
     * @param  Collection<int, stdClass>  $options  legacy rows by id
     */
    private function syncOptions(Poll $poll, Collection $options): bool
    {
        $changed = false;
        $existing = $poll->options()->get()->values();

        foreach ($options->values() as $position => $option) {
            $values = [
                'label' => mb_substr(LegacyForumText::decode($option->bezeichnung), 0, 255),
                'position' => $position,
                'needs_majority' => (string) $option->mehrheitsentscheidung === '1',
            ];

            /** @var PollOption|null $model */
            $model = $existing->firstWhere('position', $position);

            if ($model === null) {
                $poll->options()->create($values);
                $changed = true;

                continue;
            }

            $model->forceFill($values);

            if ($model->isDirty()) {
                $model->save();
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @param  Collection<int, stdClass>  $options  legacy option rows
     * @param  Collection<int, stdClass>  $votes  legacy vote rows
     * @param  array<string, int>  $unresolved
     */
    private function syncVotes(ImportReport $report, Poll $poll, Collection $options, Collection $votes, array &$unresolved): bool
    {
        $changed = false;
        $positions = $options->values()->mapWithKeys(fn (object $option, int $position) => [(int) $option->id => $position])->all();
        $modelByPosition = $poll->options()->get()->keyBy('position');

        $existingMembers = [];
        $existingNames = [];

        $existingAnonymous = 0;

        foreach ($poll->votes()->get() as $vote) {
            if ($vote->user_id !== null) {
                $existingMembers[$vote->user_id] = true;
            } elseif ($vote->voter_name === null) {
                $existingAnonymous++;
            } else {
                $existingNames[mb_strtolower((string) $vote->voter_name)] = true;
            }
        }

        $seen = [];

        foreach ($votes as $vote) {
            $position = $positions[(int) $vote->optionen_id] ?? null;

            if ($position === null) {
                $report->skipped($this->key(), 'stimme_falsche_option');

                continue;
            }

            $voter = LegacyNickname::resolve((string) $vote->nickname);
            $voterName = $voter === null ? LegacyForumText::decode($vote->nickname) : null;
            $voterName = $voterName === '' ? null : $voterName;
            $anonymous = $voter === null && $voterName === null;

            if ($voterName !== null) {
                $unresolved[$voterName] = ($unresolved[$voterName] ?? 0) + 1;
            }

            if ($anonymous) {
                // Empty legacy nickname: no duplicate check; reruns create only what is missing.
                if ($existingAnonymous > 0) {
                    $existingAnonymous--;

                    continue;
                }
            } else {
                // One vote per member (or voter name) and poll, the first one in the legacy data counts.
                $key = $voter !== null ? 'm:'.$voter->id : 'n:'.mb_strtolower((string) $voterName);

                if (isset($seen[$key])) {
                    $report->skipped($this->key(), 'stimme_doppelt');

                    continue;
                }

                $seen[$key] = true;

                if ($voter !== null ? isset($existingMembers[$voter->id]) : isset($existingNames[mb_strtolower((string) $voterName)])) {
                    continue;
                }
            }

            PollVote::query()->create([
                'poll_id' => $poll->id,
                'option_id' => $modelByPosition[$position]->id,
                'user_id' => $voter?->id,
                'voter_name' => $voterName,
                'created_at' => ForumThreadImporter::time($vote->zeit) ?? self::FALLBACK_TIME,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  Collection<int, stdClass>  $comments
     * @param  array<string, int>  $unresolved
     */
    private function syncComments(Poll $poll, Collection $comments, array &$unresolved): bool
    {
        $changed = false;
        $existing = PollComment::withTrashed()->where('poll_id', $poll->id)->get()
            ->mapWithKeys(fn (PollComment $comment) => [$this->commentKey($comment->user_id, $comment->author_name, $comment->created_at?->format('Y-m-d H:i:s'), $comment->body) => true])
            ->all();

        foreach ($comments as $comment) {
            $author = LegacyNickname::resolve((string) $comment->nickname);
            $authorName = $author === null ? (LegacyForumText::decode($comment->nickname) ?: null) : null;
            $time = ForumThreadImporter::time($comment->zeit) ?? self::FALLBACK_TIME;
            $body = LegacyForumText::decode($comment->kommentar);

            if ($authorName !== null) {
                $unresolved[$authorName] = ($unresolved[$authorName] ?? 0) + 1;
            }

            $key = $this->commentKey($author?->id, $authorName, $time, $body);

            if (isset($existing[$key])) {
                continue;
            }

            $model = new PollComment;
            $model->forceFill([
                'poll_id' => $poll->id,
                'user_id' => $author?->id,
                'author_name' => $authorName,
                'body' => $body,
                'is_legacy' => true,
                'created_at' => $time,
                'updated_at' => $time,
            ])->save();

            $existing[$key] = true;
            $changed = true;
        }

        return $changed;
    }

    private function commentKey(?int $userId, ?string $name, ?string $time, string $body): string
    {
        return ($userId ?? 'n:'.mb_strtolower((string) $name))."\0".$time."\0".$body;
    }

    /**
     * Counters from the votes in the database (imported and local ones).
     */
    private function recount(Poll $poll): bool
    {
        $changed = false;
        $perOption = PollVote::query()->where('poll_id', $poll->id)->selectRaw('option_id, count(*) as total')->groupBy('option_id')->pluck('total', 'option_id');

        foreach ($poll->options()->get() as $option) {
            $count = (int) ($perOption[$option->id] ?? 0);

            if ($option->votes_count !== $count) {
                $option->forceFill(['votes_count' => $count])->save();
                $changed = true;
            }
        }

        $total = (int) $perOption->sum();

        if ($poll->votes_count !== $total) {
            // Plain query: save() and the Eloquent builder would move updated_at away from the legacy time.
            Poll::withTrashed()->whereKey($poll->id)->toBase()->update(['votes_count' => $total]);
            $poll->setAttribute('votes_count', $total);
            $poll->syncOriginalAttribute('votes_count');
            $changed = true;
        }

        return $changed;
    }

    /**
     * Counts threads that carry poll options in the old forum but have no poll row and names their ids.
     *
     * @param  array<int, true>  $withPoll
     */
    private function reportThreadsWithoutPoll(ImportReport $report, array $withPoll): void
    {
        $ids = [];

        foreach (DB::connection(ForumStructureImporter::CONNECTION)->table('themen')->where('umfrageoptionen', '>', 0)->select('id')->lazyById() as $thread) {
            if (! isset($withPoll[(int) $thread->id])) {
                $ids[] = (int) $thread->id;
            }
        }

        if ($ids === []) {
            return;
        }

        $report->metric($this->key(), 'themen_ohne_umfrage', count($ids));
        $report->warn($this->key(), 'themen_ohne_umfrage', count($ids).' Themen mit Umfrageoptionen ohne Umfragezeile (keine Umfrage importiert), IDs: '.implode(', ', $ids));
    }
}
