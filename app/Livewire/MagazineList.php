<?php

namespace App\Livewire;

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Series;
use App\Models\Tag;
use App\Routing\ContentUrl;
use App\Support\SiteCache;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Magazine listing with filters by type, series and tag. Filter state lives in the
 * URL (?typ=&serie=&tag=&page=); unknown values are ignored, never an error.
 */
class MagazineList extends Component
{
    use WithPagination;

    /** @var mixed Type segment (news|kolumnen|rezensionen|specials); mixed, as URL input may be an array. */
    #[Url(as: 'typ', history: true)]
    public mixed $type = null;

    /** @var mixed Series slug. */
    #[Url(as: 'serie', history: true)]
    public mixed $series = null;

    /** @var mixed Tag slug. */
    #[Url(as: 'tag', history: true)]
    public mixed $tag = null;

    /** Type segment fixed by the page (/magazin/{type}); the type filter is hidden then. */
    #[Locked]
    public ?string $lockedType = null;

    public function paginationView(): string
    {
        return 'pagination.site-livewire';
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['type', 'series', 'tag'], true)) {
            $this->{$name} = $this->clean($this->{$name});
            $this->resetPage();
        }
    }

    /**
     * The snapshot must stay valid JSON: raw URL input may hold invalid UTF-8
     * (Latin-1 legacy links, scanners). Such values are dropped like unknown ones.
     */
    public function dehydrate(): void
    {
        $this->type = $this->clean($this->type);
        $this->series = $this->clean($this->series);
        $this->tag = $this->clean($this->tag);
    }

    public function resetFilters(): void
    {
        $this->type = $this->series = $this->tag = null;
        $this->resetPage();
    }

    public function render(): View
    {
        $type = $this->activeType();
        $series = $this->activeSeries();
        $tag = $this->activeTag();

        $base = $this->lockedType !== null && ($locked = ContentUrl::typeFromSegment($this->lockedType)) !== null
            ? ContentUrl::articleType($locked)
            : ContentUrl::overview('magazine');
        $query = array_filter([
            'typ' => $this->lockedType === null ? $type?->value === null ? null : basename(ContentUrl::articleType($type)) : null,
            'serie' => $series?->slug,
            'tag' => $tag?->slug,
        ], filled(...));

        $pageQuery = $query;

        $articles = Article::query()
            ->published()
            ->with('media')
            ->when($type, fn (Builder $query) => $query->where('type', $type->value))
            ->when($series, fn (Builder $query) => $query->whereHas('series', fn (Builder $q) => $q->whereKey($series->id)))
            ->when($tag, fn (Builder $query) => $query->whereHas('tags', fn (Builder $q) => $q->whereKey($tag->id)))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate((int) config('stvc.per_page.magazine'))
            ->withPath($base)
            ->appends($query)
            ->onEachSide(1);

        $currentPage = $articles->currentPage();
        $pageQuery = $currentPage > 1 ? $query + ['page' => $currentPage] : $query;

        return view('livewire.magazine-list', [
            'articles' => $articles,
            'types' => ArticleType::cases(),
            // Filter-Optionen sind fuer alle Besucher gleich: im Seiten-Cache.
            'seriesOptions' => SiteCache::remember('magazine.series-options', fn () => Series::query()->visible()
                ->whereHas('articles', fn (Builder $q) => $q->published())
                ->reorder()->orderBy('title')->orderBy('id')
                ->get(['series.id', 'series.title', 'series.slug'])),
            'tagOptions' => SiteCache::remember('magazine.tag-options', fn () => Tag::query()
                ->whereHas('articles', fn (Builder $q) => $q->published())
                ->orderBy('name')->orderBy('id')
                ->get(['tags.id', 'tags.name', 'tags.slug'])),
            'activeType' => $type,
            'activeSeries' => $series,
            'activeTag' => $tag,
            'hasFilters' => $type !== null && $this->lockedType === null || $series !== null || $tag !== null,
            'baseUrl' => $base,
            // Selbstverweisende Canonical-URL: nur gueltige Filter plus page > 1, wie die Seitenlinks.
            'canonicalUrl' => url($base.($pageQuery === [] ? '' : '?'.http_build_query($pageQuery))),
            'firstPageUrl' => $base.($query === [] ? '' : '?'.http_build_query($query)),
        ]);
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        return trim($value) !== '' ? trim($value) : null;
    }

    private function activeType(): ?ArticleType
    {
        $segment = $this->lockedType ?? $this->clean($this->type);

        return $segment === null ? null : ContentUrl::typeFromSegment($segment);
    }

    private function activeSeries(): ?Series
    {
        $slug = $this->clean($this->series);

        return $slug === null ? null : Series::query()->visible()->where('series.slug', $slug)->first();
    }

    private function activeTag(): ?Tag
    {
        $slug = $this->clean($this->tag);

        return $slug === null ? null : Tag::query()->where('slug', $slug)->first();
    }
}
