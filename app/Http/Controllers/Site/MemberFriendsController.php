<?php

namespace App\Http\Controllers\Site;

use App\Community\Friends\Friendships;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\EncodedParameter;

/** All confirmed friends of a member, closest first. Closed profiles (unreclaimed legacy accounts) have none: 404. */
class MemberFriendsController
{
    public const PER_PAGE = 50;

    public function __invoke(Friendships $friendships, string $nickname): View|RedirectResponse
    {
        $owner = User::findByNickname($nickname);

        abort_if($owner === null || $owner->isLegacyUnclaimed(), 404);

        if ($owner->name !== $nickname) {
            return redirect()->to(route('members.friends', ['nickname' => new EncodedParameter(rawurlencode($owner->name))], false), 301);
        }

        $friends = $friendships->confirmedFriends($owner)
            ->with('media')
            ->paginate(self::PER_PAGE)
            ->onEachSide(1);

        abort_if($friends->currentPage() > max(1, $friends->lastPage()), 404);

        return view('site.members.friends', [
            'owner' => $owner,
            'friends' => $friends,
            'meta' => new PageMeta(
                title: "Freunde von {$owner->name}",
                description: "Die Freunde von {$owner->name} in der STVC-Community.",
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Mitglieder', 'url' => route('members.index', [], false)],
                    ['label' => $owner->name, 'url' => (string) $owner->profileUrl()],
                    ['label' => 'Freunde', 'url' => null],
                ],
            ),
        ]);
    }
}
