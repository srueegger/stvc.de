<?php

namespace App\Models;

use App\Support\HasScopedSlug;
use Database\Factories\ArchiveSectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArchiveSection extends Model
{
    /** @use HasFactory<ArchiveSectionFactory> */
    use HasFactory, HasScopedSlug;

    protected $fillable = ['title', 'slug', 'description', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    /** @return HasMany<ArchivePage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(ArchivePage::class);
    }
}
