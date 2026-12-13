<?php

namespace App\Http\Controllers\Site;

use App\Models\User;
use App\Points\Ranks;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MemberIndexController
{
    public const PER_PAGE = 30;

    /** Sort options: query value => label; the first one is the default. */
    public const SORTS = [
        'name' => 'Nickname',
        'neueste' => 'Neueste',
        'rang' => 'Rang',
    ];

    public const SEARCH_MAX_LENGTH = 30;

    public function __invoke(Request $request): View
    {
        $sort = $request->query('sortierung');
        $sort = is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'name';

        $search = $request->query('suche');
        $search = is_string($search) ? mb_substr(trim($search), 0, self::SEARCH_MAX_LENGTH) : '';

        $activeOnly = $request->boolean('aktiv');

        $members = User::query()
            ->withPublicProfile()
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', self::escapeLike($search).'%'))
            // Active: reclaimed legacy accounts and new registrations.
            ->when($activeOnly, fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->whereNotNull('claimed_at')->orWhere('is_legacy', false),
            ))
            ->with('media')
            ->tap(fn (Builder $q) => match ($sort) {
                'neueste' => $q->orderByRaw('COALESCE(legacy_registered_at, created_at) DESC'),
                'rang' => $q->orderByRaw('(`rank` <=> ?) ASC', [Ranks::SUPERUSER])->orderByDesc('character_points'),
                default => $q,
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->onEachSide(1);

        abort_if($members->currentPage() > max(1, $members->lastPage()), 404);

        return view('site.members.index', [
            'members' => $members,
            'sort' => $sort,
            'search' => $search,
            'activeOnly' => $activeOnly,
            'meta' => new PageMeta(
                title: 'Mitglieder',
                description: 'Die Mitglieder der STVC-Community.',
                // P32 (1c): lists from page 2 on stay out of the index.
                index: $members->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Mitglieder', 'url' => null],
                ],
            ),
        ]);
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
