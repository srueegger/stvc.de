<?php

namespace App\Models;

use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comment extends Model implements LegacyMapped
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasLegacyId, SoftDeletes;

    protected $fillable = [
        'commentable_type', 'commentable_id', 'user_id', 'legacy_nickname',
        'legacy_user_id', 'body', 'is_imported', 'is_hidden', 'created_at',
    ];

    protected $attributes = [
        'is_imported' => false,
        'is_hidden' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_imported' => 'boolean',
            'is_hidden' => 'boolean',
            'legacy_user_id' => 'integer',
        ];
    }

    /**
     * Publicly shown comments. Imported legacy comments stay hidden for now
     * (Phase 2 relaxes this deliberately).
     */
    /** @param  Builder<self>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_hidden'), false)
            ->where($query->qualifyColumn('is_imported'), false);
    }

    /** @return MorphTo<Model, $this> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
