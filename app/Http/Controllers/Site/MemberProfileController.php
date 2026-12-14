<?php

namespace App\Http\Controllers\Site;

use App\Members\ProfilePresenter;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MemberProfileController
{
    public function __invoke(Request $request, string $nickname): View|RedirectResponse
    {
        $owner = User::findByNickname($nickname);

        abort_if($owner === null, 404);

        // One address per member: other spellings lead to the stored nickname.
        if ($owner->name !== $nickname) {
            return redirect()->to((string) $owner->profileUrl(), 301);
        }

        $owner->load(['profile', 'media']);

        /** @var User|null $viewer */
        $viewer = $request->user();
        $profile = ProfilePresenter::for($owner, $viewer);

        return view('site.members.show', [
            'profile' => $profile,
            // The friends section belongs to open profiles only; the view passes the member to its component.
            'friendsOf' => $profile['unclaimed'] ? null : $owner,
            'meta' => new PageMeta(
                title: $profile['name'],
                description: "Profil von {$profile['name']} in der STVC-Community.",
                // Unreclaimed legacy accounts stay out of search engines (spec, global constraints).
                index: ! $profile['unclaimed'],
                ogType: 'profile',
                image: $profile['avatar'],
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Mitglieder', 'url' => route('members.index', [], false)],
                    ['label' => $profile['name'], 'url' => null],
                ],
                jsonLd: [[
                    '@context' => 'https://schema.org',
                    '@type' => 'ProfilePage',
                    'mainEntity' => [
                        '@type' => 'Person',
                        'name' => $profile['name'],
                        'url' => url($profile['url']),
                    ],
                ]],
            ),
        ]);
    }
}
