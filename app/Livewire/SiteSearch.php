<?php

namespace App\Livewire;

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Routing\ContentUrl;
use App\Search\GroupedSearch;
use App\Search\SearchUnavailable;
use App\View\Excerpt;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Site search with live results. The term lives in the URL (?q=); the form also
 * works without JavaScript as a plain GET to /suche.
 */
class SiteSearch extends Component
{
    /** @var mixed Search term; mixed, as URL input may be an array. */
    #[Url(as: 'q', history: true)]
    public mixed $q = '';

    public function updatedQ(): void
    {
        $this->q = GroupedSearch::normalize($this->q);
    }

    /**
     * The snapshot must stay valid JSON: raw URL input may hold invalid UTF-8.
     */
    public function dehydrate(): void
    {
        $this->q = GroupedSearch::normalize($this->q);
    }

    public function render(GroupedSearch $search): View
    {
        $term = GroupedSearch::normalize($this->q);
        $searchable = GroupedSearch::isSearchable($term);
        $unavailable = false;

        try {
            $groups = $searchable ? $search->search($term) : [];
        } catch (SearchUnavailable) {
            // Already logged; the page stays usable (200), only the results are missing.
            $groups = [];
            $unavailable = true;
        }

        $labels = ['episode' => 'Episoden', 'article' => 'Magazin', 'character' => 'Charaktere', 'archive' => 'Archiv'];
        $sections = [];

        foreach ($groups as $key => $hits) {
            if ($hits->isEmpty()) {
                continue;
            }

            $sections[] = [
                'key' => $key,
                'label' => $labels[$key],
                'count' => $hits->count(),
                'items' => $hits->map(fn ($hit) => $this->present($hit))->filter()->values()->all(),
            ];
        }

        return view('livewire.site-search', [
            'term' => $term,
            'tooShort' => $term !== '' && ! $searchable,
            'unavailable' => $unavailable,
            'sections' => $sections,
        ]);
    }

    /**
     * @return array{title: string, url: string, context: ?string, excerpt: ?string}|null
     */
    private function present(Episode|Article|Character|ArchivePage $hit): ?array
    {
        $excerpt = fn (?string $text) => Excerpt::from($text, 160);

        return match (true) {
            $hit instanceof Episode => [
                'title' => $hit->title,
                'url' => ContentUrl::for($hit),
                'context' => $hit->series->title,
                'excerpt' => $excerpt(filled($hit->synopsis) ? $hit->synopsis : $hit->content),
            ],
            $hit instanceof Article => [
                'title' => $hit->title,
                'url' => ContentUrl::for($hit),
                'context' => $hit->type->label().($hit->published_at ? ', '.$hit->published_at->locale('de')->isoFormat('LL') : ''),
                'excerpt' => $excerpt(filled($hit->lead) ? $hit->lead : $hit->body),
            ],
            $hit instanceof Character => ($url = ContentUrl::canonicalCharacter($hit)) === null ? null : [
                'title' => $hit->name,
                'url' => $url,
                'context' => $hit->series->where('is_visible', true)->pluck('title')->implode(', ') ?: null,
                'excerpt' => $excerpt(filled($hit->summary) ? $hit->summary : $hit->biography_character),
            ],
            $hit instanceof ArchivePage => [
                'title' => $hit->title,
                'url' => ContentUrl::for($hit),
                'context' => $hit->section->title,
                'excerpt' => $excerpt($hit->body),
            ],
        };
    }
}
