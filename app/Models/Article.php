<?php

namespace App\Models;

use App\Enums\ArticleType;
use App\Support\HasScopedSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Article extends Model
{
    use HasFactory, HasScopedSlug;

    protected $fillable = [
        'type', 'kicker', 'title', 'slug', 'slug_year', 'lead', 'body',
        'source_name', 'source_url', 'article_series_id', 'part_number', 'views',
        'status', 'published_at', 'submitted_at', 'reviewed_by', 'created_by',
    ];

    protected $attributes = [
        'status' => 'draft',
        'views' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ArticleType::class,
            'slug_year' => 'integer',
            'part_number' => 'integer',
            'views' => 'integer',
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
