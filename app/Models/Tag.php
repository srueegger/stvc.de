<?php

namespace App\Models;

use App\Support\HasScopedSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    use HasFactory, HasScopedSlug;

    protected $fillable = ['name', 'slug'];

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->name;
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_tag');
    }
}
