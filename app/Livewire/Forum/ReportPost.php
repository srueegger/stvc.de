<?php

namespace App\Livewire\Forum;

use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Melden" at a post of the thread page: a verified member reports a visible post of someone
 * else with a reason (10–500 characters), once per post, at most 10 reports per hour.
 */
class ReportPost extends Component
{
    public const MAX_PER_HOUR = 10;

    public const SENT_MESSAGE = 'Danke, die Moderation sieht sich das an.';

    #[Locked]
    public ForumPost $post;

    public string $reason = '';

    public bool $sent = false;

    public function mount(ForumPost $post): void
    {
        $this->authorizePost($post);

        $this->post = $post;
    }

    public function report(): void
    {
        $this->authorizePost($this->post);

        /** @var User $user */
        $user = Auth::user();
        $this->reason = trim($this->reason);

        $this->validate(
            ['reason' => ['required', 'string', 'min:10', 'max:500']],
            [
                'reason.required' => 'Bitte schreib kurz, warum du den Beitrag meldest.',
                'reason.min' => 'Bitte schreib mindestens 10 Zeichen.',
                'reason.max' => 'Bitte fass dich kürzer: höchstens 500 Zeichen.',
            ],
        );

        $key = 'forum-report:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages(['reason' => 'Du hast in der letzten Stunde schon viele Beiträge gemeldet. Bitte versuch es später wieder.']);
        }

        $duplicate = ValidationException::withMessages(['reason' => 'Du hast diesen Beitrag schon gemeldet.']);

        if (ForumReport::query()->where('post_id', $this->post->id)->where('reporter_id', $user->id)->exists()) {
            throw $duplicate;
        }

        try {
            ForumReport::query()->create([
                'post_id' => $this->post->id,
                'reporter_id' => $user->id,
                'reason' => $this->reason,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $duplicate;
        }

        RateLimiter::hit($key, 3600);

        $this->reset('reason');
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.forum.report-post');
    }

    /** Invisible posts answer 404 (nothing to reveal), own or hidden posts 403. */
    private function authorizePost(ForumPost $post): void
    {
        $post->loadMissing('thread.forum');

        abort_unless(Gate::allows('view', $post), 404);
        $this->authorize('report', $post);
    }
}
