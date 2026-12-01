<?php

namespace App\Publishing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Publishing columns: status, published_at, submitted_at, reviewed_by, created_by.
 */
trait HasPublication
{
    public function initializeHasPublication(): void
    {
        $this->mergeFillable(['status', 'published_at', 'submitted_at', 'reviewed_by', 'created_by']);
        $this->mergeCasts([
            'status' => PublicationStatus::class,
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
        ]);

        if (! array_key_exists('status', $this->attributes)) {
            $this->attributes['status'] = PublicationStatus::Draft->value;
        }
    }

    /**
     * Live items only: published and not in the future.
     */
    public function scopePublished(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PublicationStatus::Published->value)
            ->where($query->qualifyColumn('published_at'), '<=', now());
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
