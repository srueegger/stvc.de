<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * stvcforum.status (statustyp '1' = thread favourite, zusatzangaben 1 = with e-mail) →
 * ForumSubscription. Pairs (nickname, thread) are deduplicated; the e-mail flag is set when
 * any row of the pair has it. Each member is imported once: afterwards
 * users.forum_legacy_subscriptions_imported_at is set, so subscriptions cancelled in the new
 * system are not created again. Subscriptions of a merged thread go to its final target.
 */
class ForumSubscriptionImporter extends Importer
{
    public function key(): string
    {
        return 'forum_subscriptions';
    }

    public function run(ImportReport $report): void
    {
        $type = $this->key();

        /** @var array<int, array{user: User, threads: array<int, array{email: bool, time: int}>}> $members */
        $members = [];
        $unresolved = [];
        $threads = $this->threadTargets();

        $rows = ForumStructureImporter::connection()->table('status')->where('statustyp', '1')->lazyById();

        foreach ($rows as $row) {
            $user = LegacyNickname::resolve((string) $row->nickname);

            if ($user === null) {
                $name = LegacyForumText::decode($row->nickname);
                $unresolved[$name] = ($unresolved[$name] ?? 0) + 1;
                $report->skipped($type, 'nickname_unbekannt');

                continue;
            }

            $threadId = $threads[(int) $row->statuswert] ?? null;

            if ($threadId === null) {
                $report->skipped($type, 'thema_unbekannt');

                continue;
            }

            $members[$user->id] ??= ['user' => $user, 'threads' => []];
            $pair = $members[$user->id]['threads'][$threadId] ?? null;

            if ($pair !== null) {
                $report->skipped($type, 'doppelt');
            }

            $members[$user->id]['threads'][$threadId] = [
                'email' => ($pair['email'] ?? false) || (int) $row->zusatzangaben === 1,
                'time' => min($pair['time'] ?? PHP_INT_MAX, (int) $row->zeit),
            ];
        }

        foreach ($members as $member) {
            $this->importMember($report, $member['user'], $member['threads']);
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Abos');
    }

    /**
     * Imported, not deleted thread id => thread to subscribe (finalTarget() for merged threads).
     *
     * @return array<int, int>
     */
    private function threadTargets(): array
    {
        $targets = [];

        foreach (ForumThread::query()->select(['id', 'merged_into_id'])->lazyById() as $thread) {
            $targets[$thread->id] = $thread->merged_into_id === null ? $thread->id : $thread->finalTarget()->id;
        }

        return $targets;
    }

    /**
     * @param  array<int, array{email: bool, time: int}>  $threads
     */
    private function importMember(ImportReport $report, User $user, array $threads): void
    {
        $type = $this->key();

        if ($user->forum_legacy_subscriptions_imported_at !== null) {
            foreach ($threads as $ignored) {
                $report->skipped($type, 'unchanged');
            }

            return;
        }

        try {
            $created = DB::transaction(function () use ($user, $threads): int {
                $existing = array_flip(ForumSubscription::query()->where('user_id', $user->id)->pluck('thread_id')->map(fn ($id) => (int) $id)->all());
                $created = 0;

                foreach ($threads as $threadId => $pair) {
                    if (isset($existing[$threadId])) {
                        continue;
                    }

                    $time = ForumThreadImporter::time($pair['time']) ?? now()->format('Y-m-d H:i:s');
                    (new ForumSubscription)->forceFill([
                        'user_id' => $user->id,
                        'thread_id' => $threadId,
                        'notify_by_email' => $pair['email'],
                        'created_at' => $time,
                        'updated_at' => $time,
                    ])->save();
                    $created++;
                }

                DB::table('users')->where('id', $user->id)->update(['forum_legacy_subscriptions_imported_at' => now()]);

                return $created;
            });
        } catch (Throwable $e) {
            $report->error($type, "users:{$user->id}", $e);

            return;
        }

        for ($i = 0; $i < $created; $i++) {
            $report->created($type);
        }

        for ($i = count($threads) - $created; $i > 0; $i--) {
            $report->skipped($type, 'vorhanden');
        }
    }
}
