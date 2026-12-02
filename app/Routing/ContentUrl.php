<?php

namespace App\Routing;

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Page;
use App\Models\Season;
use App\Models\Series;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use TypeError;

/**
 * Public URLs of the content (relative paths). This is the binding contract the
 * frontend routes implement; redirects and rewritten links point here:
 *
 *   Series        /serien/{series}
 *   Season        /serien/{series}/staffel-{n}
 *   Characters    /serien/{series}/charaktere, gallery /serien/{series}/galerie
 *   Episode       /serien/{series}/staffel-{n}/{episode}, without season (films) /serien/{series}/{episode}
 *   Character     /serien/{first series}/charaktere/{character}
 *   Article       /magazin/{news|kolumnen|rezensionen|specials}/{slug_year}/{slug}
 *   ArchivePage   /archiv/{section}/{page}, ArchiveSection /archiv/{section}
 *   Author        /autoren/{author}
 *   Page          /{slug}
 */
class ContentUrl
{
    private const OVERVIEWS = [
        'home' => '/',
        'series' => '/serien',
        'magazine' => '/magazin',
        'archive' => '/archiv',
        'community' => '/community',
        'imprint' => '/impressum',
        'search' => '/suche',
        'team' => '/team',
    ];

    /**
     * @throws InvalidArgumentException for models without public URL (or a character without series)
     * @throws TypeError when a relation the URL is built from (series, section) is missing
     */
    public static function for(Model $model): string
    {
        return match (true) {
            $model instanceof Series => '/serien/'.$model->slug,
            $model instanceof Season => self::for($model->series).'/staffel-'.$model->number,
            $model instanceof Episode => self::episode($model),
            $model instanceof Character => self::character($model),
            $model instanceof Article => self::articleType($model->type).'/'.$model->slug_year.'/'.$model->slug,
            $model instanceof ArchiveSection => '/archiv/'.$model->slug,
            $model instanceof ArchivePage => self::for($model->section).'/'.$model->slug,
            $model instanceof Author => '/autoren/'.$model->slug,
            $model instanceof Page => '/'.$model->slug,
            default => throw new InvalidArgumentException('Keine oeffentliche URL fuer '.$model::class.'.'),
        };
    }

    /**
     * Overview pages: home, series, magazine, archive, community, imprint, search, team.
     */
    public static function overview(string $key): string
    {
        return self::OVERVIEWS[$key] ?? throw new InvalidArgumentException("Unbekannte Uebersicht '{$key}'.");
    }

    /**
     * Magazine listing of one article type, e.g. /magazin/kolumnen.
     */
    public static function articleType(ArticleType $type): string
    {
        return '/magazin/'.match ($type) {
            ArticleType::News => 'news',
            ArticleType::Focus => 'kolumnen',
            ArticleType::Review => 'rezensionen',
            ArticleType::Special => 'specials',
        };
    }

    /**
     * Magazine listing, optionally narrowed to a type (path), a series and a tag (query),
     * e.g. /magazin/rezensionen?serie=voyager&tag=rueckblick.
     */
    public static function magazine(?ArticleType $type = null, ?Series $series = null, ?Tag $tag = null): string
    {
        $query = array_filter(['serie' => $series?->slug, 'tag' => $tag?->slug], filled(...));

        return ($type === null ? self::overview('magazine') : self::articleType($type))
            .($query === [] ? '' : '?'.http_build_query($query));
    }

    /**
     * Article type of a magazine segment (inverse of articleType()), e.g. kolumnen => Focus.
     */
    public static function typeFromSegment(string $segment): ?ArticleType
    {
        foreach (ArticleType::cases() as $type) {
            if (self::articleType($type) === '/magazin/'.$segment) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Character list of a series.
     */
    public static function seriesCharacters(Series $series): string
    {
        return self::for($series).'/charaktere';
    }

    /**
     * Image gallery of a series.
     */
    public static function seriesGallery(Series $series): string
    {
        return self::for($series).'/galerie';
    }

    /**
     * Character page below a given series.
     */
    public static function characterIn(Character $character, Series $series): string
    {
        return self::for($series)."/charaktere/{$character->slug}";
    }

    /**
     * Canonical URL of a character: below its first VISIBLE series, or null when
     * there is none (then the character has no public page).
     */
    public static function canonicalCharacter(Character $character): ?string
    {
        $series = $character->relationLoaded('series')
            ? $character->series->where('is_visible', true)->sortBy([['sort', 'asc'], ['id', 'asc']])->first()
            : $character->series()->visible()->orderBy('series.sort')->orderBy('series.id')->first();

        return $series === null ? null : self::characterIn($character, $series);
    }

    private static function episode(Episode $episode): string
    {
        $base = self::for($episode->series);
        $season = $episode->season;

        return $season === null
            ? "{$base}/{$episode->slug}"
            : "{$base}/staffel-{$season->number}/{$episode->slug}";
    }

    /**
     * The first series in series order (Series has a global sort scope).
     */
    private static function character(Character $character): string
    {
        $series = $character->relationLoaded('series')
            ? $character->series->sortBy('sort')->first()
            : $character->series()->first();

        if ($series === null) {
            throw new InvalidArgumentException("Charakter {$character->id} ohne Serie hat keine URL.");
        }

        return self::for($series)."/charaktere/{$character->slug}";
    }
}
