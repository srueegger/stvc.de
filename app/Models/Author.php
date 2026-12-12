<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use App\Support\LegacyMapped;
use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;

class Author extends Model implements HasMedia, LegacyMapped
{
    /** @use HasFactory<AuthorFactory> */
    use HasFactory, HasLegacyId, HasScopedSlug, HasStvcMedia;

    protected function hasGalleryCollection(): bool
    {
        return false;
    }

    protected $fillable = ['user_id', 'name', 'slug', 'bio', 'is_public_profile', 'is_anonymized'];

    protected function casts(): array
    {
        return [
            'is_public_profile' => 'boolean',
            'bio' => SanitizedHtml::class,
            'is_anonymized' => 'boolean',
        ];
    }

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->name;
    }

    /** @return Attribute<string, never> */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->is_anonymized ? 'Ehemaliges Redaktionsmitglied' : $this->name);
    }

    /**
     * May the author page be shown and linked? The single place for this rule: anonymized
     * authors never, otherwise with a public profile or at least one published article.
     * Uses the preloaded `has_published_articles` attribute (withExists) when present.
     */
    public function hasPublicPage(): bool
    {
        if ($this->is_anonymized) {
            return false;
        }

        if ($this->is_public_profile) {
            return true;
        }

        return array_key_exists('has_published_articles', $this->attributes)
            ? (bool) $this->attributes['has_published_articles']
            : $this->articles()->published()->exists();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Article, $this> */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_author');
    }
}
