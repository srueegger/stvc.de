<?php

namespace App\Livewire\Community;

use App\Community\Friends\Friendships;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Freunde" section of a profile: count, the closest friends and the button of the viewer with
 * its states (ask, request sent, answer, deepen, deepening asked, end after confirmation).
 * Only for open profiles; guests, the member themself and closed profiles see no button.
 */
class FriendshipButton extends Component
{
    public const PREVIEW = 8;

    #[Locked]
    public User $member;

    public bool $confirmingEnd = false;

    public function mount(User $member): void
    {
        $this->member = $member;
    }

    public function request(): void
    {
        app(Friendships::class)->request($this->viewer(), $this->member);
        $this->confirmingEnd = false;
    }

    public function cancel(): void
    {
        app(Friendships::class)->cancel($this->viewer(), $this->friendship());
    }

    public function accept(): void
    {
        app(Friendships::class)->accept($this->viewer(), $this->friendship());
    }

    public function decline(): void
    {
        app(Friendships::class)->decline($this->viewer(), $this->friendship());
    }

    public function askEnd(): void
    {
        $this->confirmingEnd = true;
    }

    public function abortEnd(): void
    {
        $this->confirmingEnd = false;
    }

    public function confirmEnd(): void
    {
        $this->confirmingEnd = false;
        app(Friendships::class)->end($this->viewer(), $this->friendship());
    }

    public function render(): View
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();
        $friendship = null;
        $asked = $received = false;
        $canAct = $viewer !== null && $viewer->isVerifiedMember() && $viewer->id !== $this->member->id && $this->member->isVerifiedMember();

        if ($viewer !== null && $canAct) {
            $friendship = app(Friendships::class)->between($viewer, $this->member);
            $asked = $friendship?->pending_by_id === $viewer->id;
            $received = $friendship?->pending_by_id !== null && ! $asked;
        }

        return view('livewire.community.friendship-button', [
            'count' => $this->member->confirmedFriendsCount(),
            'friends' => app(Friendships::class)->confirmedFriends($this->member)->with('media')->limit(self::PREVIEW)->get(),
            'canAct' => $canAct,
            'friendship' => $friendship,
            'asked' => $asked,
            'received' => $received,
        ]);
    }

    private function viewer(): User
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();
        abort_if($viewer === null, 403);

        return $viewer;
    }

    private function friendship(): Friendship
    {
        $friendship = app(Friendships::class)->between($this->viewer(), $this->member);

        if ($friendship === null) {
            throw ValidationException::withMessages(['friendship' => 'Es gibt keine offene Anfrage.']);
        }

        return $friendship;
    }
}
