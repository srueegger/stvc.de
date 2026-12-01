<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;

class Author extends Model implements HasMedia
{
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

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->is_anonymized ? 'Ehemaliges Redaktionsmitglied' : $this->name);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_author');
    }
}
