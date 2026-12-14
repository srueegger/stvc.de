<?php

namespace App\Community\Polls;

use App\Forum\Moderation\ModerationLog;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\User;
use App\View\ForumFormat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Comments on community polls: plain text of 1 to 1'000 characters, 10 per 10 minutes and member, only
 * on the current poll. Violations are ValidationExceptions with a German message (key `body` for the
 * text, `comment` for the situation).
 */
final class PollCommenting
{
    public const BODY_MAX = 1000;

    public const MAX_PER_WINDOW = 10;

    public const WINDOW_SECONDS = 600;

    /**
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function add(User $user, Poll $poll, string $body): PollComment
    {
        if (! $user->isVerifiedMember()) {
            throw new AuthorizationException('Nur bestätigte Mitglieder kommentieren.');
        }

        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));

        if ($body === '') {
            $this->fail('body', 'Schreibe zuerst einen Kommentar.');
        }

        if (mb_strlen($body) > self::BODY_MAX) {
            $this->fail('body', 'Ein Kommentar darf höchstens '.ForumFormat::count(self::BODY_MAX).' Zeichen lang sein.');
        }

        if (! $poll->isOpen() || $poll->isForumPoll()) {
            $this->fail('comment', 'Diese Umfrage ist archiviert: Kommentieren ist nicht mehr möglich.');
        }

        $key = 'poll-comment:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_WINDOW)) {
            $this->fail('comment', 'Du hast in den letzten 10 Minuten schon '.self::MAX_PER_WINDOW.' Kommentare geschrieben. Versuche es in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' Minuten wieder.');
        }

        $comment = PollComment::query()->create([
            'poll_id' => $poll->id,
            'user_id' => $user->id,
            'body' => $body,
        ]);

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return $comment;
    }

    /** The author, admins and global moderators delete; only moderator use is logged (ids, never the text). */
    public function delete(User $by, PollComment $comment): void
    {
        Gate::forUser($by)->authorize('delete', $comment);

        $comment->delete();

        if ($comment->user_id !== $by->id) {
            ModerationLog::record($by, 'poll-comment-deleted', $comment, [
                'comment_id' => $comment->id,
                'poll_id' => $comment->poll_id,
                'user_id' => $comment->user_id,
            ]);
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
