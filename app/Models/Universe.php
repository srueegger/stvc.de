<?php

namespace App\Models;

use App\Support\HasScopedSlug;
use Database\Factories\UniverseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Universe extends Model
{
    /** @use HasFactory<UniverseFactory> */
    use HasFactory, HasScopedSlug;

    protected $fillable = ['name', 'slug', 'sort'];

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->name;
    }

    /** @return HasMany<Series, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(Series::class);
    }
}
