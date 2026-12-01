<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Publishing\HasPublication;
use App\Search\PublishedSearchable;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use App\Support\HasStvcMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;

class Character extends Model implements HasMedia
{
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug, HasStvcMedia, PublishedSearchable;

    protected $fillable = [
        'name', 'slug', 'actor_name', 'summary', 'biography_character',
        'biography_actor', 'rank', 'birth_date_text', 'birth_place',
        'actor_birth_date', 'actor_birth_place', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'actor_birth_date' => 'date',
            'biography_character' => SanitizedHtml::class,
            'biography_actor' => SanitizedHtml::class,
            'sort' => 'integer',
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

    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Series::class, 'character_series');
    }

    public function searchType(): string
    {
        return 'character';
    }

    public function searchTitle(): string
    {
        return $this->name;
    }

    protected function searchTextParts(): array
    {
        return [$this->actor_name, $this->summary, $this->biography_character, $this->biography_actor];
    }

    public function searchSeriesSlugs(): array
    {
        return $this->series->pluck('slug')->all();
    }
}
