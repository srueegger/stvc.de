<?php

namespace App\Http\Controllers\Site;

use App\Enums\ArticleType;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Page;
use App\Models\Universe;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class HomeController
{
    public function __invoke(): View
    {
        $published = fn (): Builder => Article::query()->published()->with('media')
            ->orderByDesc('published_at')->orderByDesc('id');

        $lead = $published()->whereHas('media', fn ($q) => $q->where('collection_name', 'cover'))->first()
            ?? $published()->first();

        $news = $published()->where('type', ArticleType::News)
            ->when($lead, fn (Builder $q) => $q->whereKeyNot($lead->getKey()))
            ->limit(6)->get();

        $legacyUrl = config('stvc.legacy_site_url');
        $legacyUrl = is_string($legacyUrl) && preg_match('#^https?://\S+$#i', $legacyUrl) === 1 ? $legacyUrl : null;

        return view('site.home', [
            'lead' => $lead,
            'news' => $news,
            'latestReview' => $published()->where('type', ArticleType::Review)->first(),
            'latestFocus' => $published()->where('type', ArticleType::Focus)->first(),
            'universes' => Universe::query()
                ->with(['series' => fn ($q) => $q->visible()->with('media')->reorder()->orderBy('sort')->orderBy('title')])
                ->orderBy('sort')->orderBy('id')->get()
                ->filter(fn (Universe $universe) => $universe->series->isNotEmpty())->values(),
            'archiveSections' => ArchiveSection::query()
                ->withCount(['pages' => fn ($q) => $q->published()])
                ->orderBy('sort')->orderBy('id')->get(),
            'community' => Page::query()->published()->where('slug', 'community')->first(),
            'legacyUrl' => $legacyUrl,
            'meta' => new PageMeta(
                title: (string) config('stvc.site.name'),
                description: (string) config('stvc.site.description'),
            ),
        ]);
    }
}
