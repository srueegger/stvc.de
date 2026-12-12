<?php

namespace App\Search;

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Routing\ContentResolver;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Site search over all public content types, grouped by type. Only the term
 * reaches the search engine (never filter syntax). Every hit is checked again
 * against the database, so a stale index can never expose unpublished content.
 * An engine failure is logged and surfaces as SearchUnavailable.
 */
class GroupedSearch
{
    /** Longest term that is searched; longer input is cut. */
    public const MAX_LENGTH = 100;

    /** The engine returns this many times the limit, so hits of hidden series do not crowd out visible ones. */
    public const OVERFETCH = 3;

    public function __construct(private readonly ContentResolver $resolver) {}

    /**
     * Control characters and invalid UTF-8 removed, whitespace squeezed, cut to MAX_LENGTH.
     */
    public static function normalize(mixed $term): string
    {
        if (! is_string($term)) {
            return '';
        }

        $term = mb_scrub($term, 'UTF-8');
        $term = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $term) ?? '';

        return trim(mb_substr(trim(preg_replace('/\s+/u', ' ', $term) ?? ''), 0, self::MAX_LENGTH));
    }

    public static function isSearchable(string $term): bool
    {
        return mb_strlen($term) >= (int) config('stvc.search.min_length');
    }

    /**
     * @return array{episode: Collection<int, Episode>, article: Collection<int, Article>, character: Collection<int, Character>, archive: Collection<int, ArchivePage>}
     *
     * @throws SearchUnavailable when the search engine fails
     */
    public function search(string $term, ?int $perType = null): array
    {
        $term = self::normalize($term);

        if (! self::isSearchable($term)) {
            return [
                'episode' => new Collection,
                'article' => new Collection,
                'character' => new Collection,
                'archive' => new Collection,
            ];
        }

        $limit = $perType ?? (int) config('stvc.search.per_type');

        try {
            return [
                'episode' => $this->hits(Episode::class, $term, $limit, ['series', 'season', 'media']),
                'article' => $this->hits(Article::class, $term, $limit, ['media']),
                'character' => $this->hits(Character::class, $term, $limit, ['series', 'media']),
                'archive' => $this->hits(ArchivePage::class, $term, $limit, ['section']),
            ];
        } catch (Exception $e) {
            Log::error('Suche nicht verfügbar: Die Suchmaschine hat einen Fehler gemeldet.', ['exception' => $e]);

            throw new SearchUnavailable('Die Suche ist gerade nicht verfügbar.', previous: $e);
        }
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $model
     * @param  list<string>  $with
     * @return Collection<int, TModel>
     */
    private function hits(string $model, string $term, int $limit, array $with): Collection
    {
        /** @var \Laravel\Scout\Builder<TModel> $search */
        $search = call_user_func([$model, 'search'], $term);

        /** @var Collection<int, TModel> $found */
        $found = $search
            ->query(fn (Builder $query) => $query->scopes(['published'])->with($with))
            ->take($limit * self::OVERFETCH)
            ->get();

        /** @var Collection<int, TModel> $public */
        $public = $found->filter(fn ($hit) => $this->resolver->isPublic($hit))->take($limit)->values();

        return $public;
    }
}
