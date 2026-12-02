<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\LegacyMapped;
use Database\Factories\ArticleSeriesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A multi-part editorial series (Focus columns), not a TV series.
 */
class ArticleSeries extends Model implements LegacyMapped
{
    /** @use HasFactory<ArticleSeriesFactory> */
    use HasFactory, HasLegacyId, HasScopedSlug;

    protected $table = 'article_series';

    protected $fillable = ['title', 'slug', 'description'];

    protected function casts(): array
    {
        return ['description' => SanitizedHtml::class];
    }

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    /** @return HasMany<Article, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class)->orderBy('part_number');
    }
}
