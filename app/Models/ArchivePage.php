<?php

namespace App\Models;

use App\Publishing\HasPublication;
use App\Support\HasLegacyId;
use App\Support\HasScopedSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchivePage extends Model
{
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug;

    protected $fillable = ['archive_section_id', 'title', 'slug', 'body', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function slugScope(): array
    {
        return ['archive_section_id'];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ArchiveSection::class, 'archive_section_id');
    }
}
