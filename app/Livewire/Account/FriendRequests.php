<?php

namespace App\Livewire\Account;

use App\Community\Friends\Friendships;
use App\Models\Friendship;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** /konto/freunde: friendship requests waiting for the member and the ones they made, with the answers. */
class FriendRequests extends Component
{
    public ?string $status = null;

    public function accept(int $friendship): void
    {
        app(Friendships::class)->accept($this->user(), $this->find($friendship));
        $this->status = 'Die Anfrage ist angenommen.';
    }

    public function decline(int $friendship): void
    {
        app(Friendships::class)->decline($this->user(), $this->find($friendship));
        $this->status = 'Die Anfrage ist abgelehnt.';
    }

    public function cancel(int $friendship): void
    {
        app(Friendships::class)->cancel($this->user(), $this->find($friendship));
        $this->status = 'Die Anfrage ist zurückgenommen.';
    }

    public function render(): View
    {
        $user = $this->user();
        $open = Friendship::query()
            ->involving($user)
            ->whereNotNull('pending_by_id')
            ->with(['user.media', 'friend.media'])
            ->oldest('requested_at')
            ->oldest('id')
            ->get();

        return view('livewire.account.friend-requests', [
            'user' => $user,
            'received' => $open->where('pending_by_id', '!=', $user->id)->values(),
            'sent' => $open->where('pending_by_id', $user->id)->values(),
            'friendsCount' => $user->confirmedFriendsCount(),
        ])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Freunde und Anfragen',
                description: 'Deine Freundschaftsanfragen im STVC.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Konto', 'url' => route('account.show', [], false)],
                    ['label' => 'Freunde', 'url' => null],
                ],
            ),
        ]);
    }

    private function user(): User
    {
        /** @var User|null $user */
        $user = Auth::user();
        abort_if($user === null, 403);

        return $user;
    }

    /**
     * The row by id; whether it is the member's own is decided by the service (403 for strangers).
     * A row that is gone (the other side acted meanwhile) is a validation message, not a 404.
     */
    private function find(int $id): Friendship
    {
        return Friendship::query()->find($id)
            ?? throw ValidationException::withMessages(['friendship' => 'Diese Freundschaft gibt es nicht mehr.']);
    }
}
