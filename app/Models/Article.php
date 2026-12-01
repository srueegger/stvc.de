<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Enums\ArticleType;
use App\Publishing\HasPublication;
use App\Search\PublishedSearchable;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\HasMedia;

class Article extends Model implements HasMedia
{
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug, HasStvcMedia, PublishedSearchable;

    protected function hasGalleryCollection(): bool
    {
        return false;
    }

    protected $fillable = [
        'type', 'kicker', 'title', 'slug', 'slug_year', 'lead', 'body',
        'source_name', 'source_url', 'article_series_id', 'part_number', 'views',
    ];

    protected $attributes = [
        'views' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ArticleType::class,
            'body' => SanitizedHtml::class,
            'slug_year' => 'integer',
            'part_number' => 'integer',
            'views' => 'integer',
        ];
    }

    /**
     * The slug is unique per type and year (slug_year).
     */
    public function slugScope(): array
    {
        return ['type', 'slug_year'];
    }

    /**
     * slug_year is fixed on creation (published_at year, else current year)
     * and never changes, so URLs stay stable.
     */
    protected function prepareSlugScope(): void
    {
        if ($this->getAttribute('slug_year') === null) {
            $this->setAttribute('slug_year', ($this->published_at ?? now())->year);
        }
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'article_author');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'article_tag');
    }

    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Series::class, 'article_series_link');
    }

    public function articleSeries(): BelongsTo
    {
        return $this->belongsTo(ArticleSeries::class);
    }

    public function reviewSubject(): HasOne
    {
        return $this->hasOne(ReviewSubject::class);
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function searchType(): string
    {
        return 'article';
    }

    public function searchTitle(): string
    {
        return $this->title;
    }

    protected function searchTextParts(): array
    {
        return [$this->kicker, $this->lead, $this->body];
    }

    public function searchSeriesSlugs(): array
    {
        return $this->series->pluck('slug')->all();
    }
}
