<?php

namespace App\Models;

use App\Publishing\HasPublication;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Character extends Model
{
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug;

    protected $fillable = [
        'name', 'slug', 'actor_name', 'summary', 'biography_character',
        'biography_actor', 'rank', 'birth_date_text', 'birth_place',
        'actor_birth_date', 'actor_birth_place', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'actor_birth_date' => 'date',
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
}
