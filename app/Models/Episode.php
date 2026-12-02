<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Publishing\HasPublication;
use App\Publishing\Publishable;
use App\Search\PublishedSearchable;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use App\Support\LegacyMapped;
use Database\Factories\EpisodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\HasMedia;

class Episode extends Model implements HasMedia, LegacyMapped, Publishable
{
    /** @use HasFactory<EpisodeFactory> */
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug, HasStvcMedia, PublishedSearchable;

    protected $fillable = [
        'series_id', 'season_id', 'number_in_season', 'number_overall', 'title',
        'original_title', 'slug', 'synopsis', 'content', 'critique', 'verdict',
        'rating', 'director', 'story_by', 'written_by', 'guest_stars',
        'aired_de', 'aired_us',
    ];

    protected function casts(): array
    {
        return [
            'number_in_season' => 'integer',
            'content' => SanitizedHtml::class,
            'critique' => SanitizedHtml::class,
            'verdict' => SanitizedHtml::class,
            'number_overall' => 'integer',
            'rating' => 'decimal:1',
            'aired_de' => 'date',
            'aired_us' => 'date',
        ];
    }

    public function slugScope(): array
    {
        return ['series_id'];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    /** @return BelongsTo<Series, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return HasMany<EpisodeViewership, $this> */
    public function viewerships(): HasMany
    {
        return $this->hasMany(EpisodeViewership::class);
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function searchType(): string
    {
        return 'episode';
    }

    public function searchTitle(): string
    {
        return $this->title;
    }

    /** @return list<string|null> */
    protected function searchTextParts(): array
    {
        return [$this->original_title, $this->synopsis, $this->content, $this->critique, $this->verdict];
    }

    /** @return array<int, string> */
    public function searchSeriesSlugs(): array
    {
        return array_filter([$this->series?->slug]);
    }
}
