<?php

namespace App\Http\Controllers\Site\Forum;

use App\Models\User;
use App\Search\ForumSearch;
use App\Search\GroupedSearch;
use App\Search\SearchUnavailable;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** GET /forum/suche?q=…: search in the posts of the forums the visitor may see (noindex). */
class ForumSearchController
{
    public function __invoke(Request $request, ForumSearch $search): View
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $term = GroupedSearch::normalize($request->query('q'));
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $unavailable = false;

        try {
            $hits = $search->search($term, $viewer, $page);
        } catch (SearchUnavailable) {
            // Already logged; the page stays usable (200), only the results are missing.
            $hits = null;
            $unavailable = true;
        }

        return view('site.forum.search', [
            'term' => $term,
            'tooShort' => $term !== '' && ! GroupedSearch::isSearchable($term),
            'unavailable' => $unavailable,
            'hits' => $hits,
            'meta' => new PageMeta(
                title: 'Forensuche',
                description: 'Suche in den Beiträgen des STVC-Forums.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => 'Suche', 'url' => null],
                ],
            ),
        ]);
    }
}
