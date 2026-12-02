<?php

namespace App\Publishing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Publishing columns: status, published_at, submitted_at, reviewed_by, created_by.
 * They are deliberately NOT mass-assignable: only PublicationWorkflow (forceFill)
 * and factories change them.
 */
trait HasPublication
{
    public static function bootHasPublication(): void
    {
        static::creating(function ($model) {
            if ($model->getAttribute('created_by') === null && auth()->id() !== null) {
                $model->setAttribute('created_by', auth()->id());
            }
        });
    }

    public function initializeHasPublication(): void
    {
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
     *
     * @param  Builder<static>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PublicationStatus::Published->value)
            ->where($query->qualifyColumn('published_at'), '<=', now());
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
