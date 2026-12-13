<?php

namespace App\Forum\Moderation;

use App\Models\ForumPost;
use App\Models\MemberWarning;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A moderator warns the author of a post (level 1–5, reason up to 255 characters). Only
 * authors with an account (not anonymized), never oneself. Blocking stays with the admins.
 */
class WarnMember
{
    public const SELF_MESSAGE = 'Dich selbst kannst du nicht verwarnen.';

    public const NO_ACCOUNT_MESSAGE = 'Verwarnen geht nur bei Mitgliedern mit Konto.';

    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumPost $post, mixed $level, mixed $reason): MemberWarning
    {
        Gate::forUser($moderator)->authorize('moderate', $post);

        $author = $post->author;

        if ($author === null || $author->isAnonymized()) {
            throw ValidationException::withMessages(['post' => self::NO_ACCOUNT_MESSAGE]);
        }

        if ($author->is($moderator)) {
            throw ValidationException::withMessages(['post' => self::SELF_MESSAGE]);
        }

        $data = Validator::make(
            ['level' => $level, 'reason' => is_string($reason) ? trim($reason) : $reason],
            [
                'level' => ['required', 'integer', 'between:'.MemberWarning::MIN_LEVEL.','.MemberWarning::MAX_LEVEL],
                'reason' => ['required', 'string', 'max:255'],
            ],
            [
                'level.required' => 'Bitte wähle eine Stufe.',
                'level.integer' => 'Bitte wähle eine Stufe von 1 bis 5.',
                'level.between' => 'Bitte wähle eine Stufe von 1 bis 5.',
                'reason.required' => 'Bitte gib einen Grund an.',
                'reason.max' => 'Der Grund darf höchstens 255 Zeichen lang sein.',
            ],
        )->validate();

        $warning = MemberWarning::query()->create([
            'user_id' => $author->id,
            'issued_by_id' => $moderator->id,
            'post_id' => $post->id,
            'level' => (int) $data['level'],
            'reason' => $data['reason'],
            'is_active' => true,
            'issued_at' => now(),
        ]);

        ModerationLog::record($moderator, 'member-warned', $warning, [
            'warning_id' => $warning->id,
            'user_id' => $author->id,
            'post_id' => $post->id,
        ]);

        return $warning;
    }
}
