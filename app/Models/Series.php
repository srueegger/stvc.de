<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Enums\SeriesType;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use App\Support\LegacyMapped;
use Database\Factories\SeriesFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

class Series extends Model implements HasMedia, LegacyMapped
{
    /** @use HasFactory<SeriesFactory> */
    use HasFactory, HasLegacyId, HasScopedSlug, HasStvcMedia;

    protected $fillable = [
        'universe_id', 'title', 'short_title', 'slug', 'type', 'year_start',
        'year_end', 'description', 'sort', 'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'type' => SeriesType::class,
            'description' => SanitizedHtml::class,
            'year_start' => 'integer',
            'year_end' => 'integer',
            'sort' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('sorted', fn (Builder $query) => $query->orderBy('series.sort'));
    }

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    /** @param  Builder<self>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('series.is_visible', true);
    }

    /** @return BelongsTo<Universe, $this> */
    public function universe(): BelongsTo
    {
        return $this->belongsTo(Universe::class);
    }

    /** @return HasMany<Season, $this> */
    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class);
    }

    /** @return HasMany<Episode, $this> */
    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }

    /** @return BelongsToMany<Character, $this> */
    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'character_series');
    }

    /** @return BelongsToMany<Article, $this> */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_series_link');
    }
}
