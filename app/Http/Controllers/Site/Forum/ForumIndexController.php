<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\ThreadReads;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/** Forum overview: categories as sections, in each the forums the visitor may see. */
class ForumIndexController
{
    public function __invoke(Request $request, ThreadReads $reads): View
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        $categories = ForumCategory::query()
            ->whereHas('forums', fn (Builder $q) => $q->visibleTo($viewer))
            ->with(['forums' => fn (HasMany $q) => $q
                ->visibleTo($viewer)
                ->orderBy('position')
                ->orderBy('name')
                ->with(['lastPost.thread', 'lastPost.author'])])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        $forums = $categories->flatMap(fn (ForumCategory $c) => $c->forums)->values();
        $unread = $viewer?->isVerifiedMember() ? $reads->unreadForumIds($viewer, $forums) : [];

        return view('site.forum.index', [
            'categories' => $categories,
            'unread' => array_flip($unread),
            'meta' => new PageMeta(
                title: 'Forum',
                description: 'Das Forum der STVC-Community: Diskussionen rund um Star Trek.',
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => null],
                ],
            ),
        ]);
    }
}
