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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

class ArchivePage extends Model implements HasMedia
{
    use HasFactory, HasLegacyId, HasPublication, HasScopedSlug, HasStvcMedia, PublishedSearchable;

    protected function hasAttachmentsCollection(): bool
    {
        return true;
    }

    protected $fillable = ['archive_section_id', 'title', 'slug', 'body', 'sort'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'body' => SanitizedHtml::class,
        ];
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

    public function searchType(): string
    {
        return 'archive';
    }

    public function searchTitle(): string
    {
        return $this->title;
    }

    protected function searchTextParts(): array
    {
        return [$this->body];
    }

    protected function searchEagerLoads(): array
    {
        return [];
    }
}
