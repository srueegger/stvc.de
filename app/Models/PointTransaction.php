<?php

namespace App\Models;

use App\Points\PointReason;
use Database\Factories\PointTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One booking of a member's points; `amount` is signed. Written by App\Points\Points only. */
class PointTransaction extends Model
{
    /** @use HasFactory<PointTransactionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'reason', 'amount', 'base_amount', 'happy_hour', 'counts_toward_limit',
        'subject_type', 'subject_id', 'reverses_id', 'by_id', 'note', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'reason' => PointReason::class,
            'amount' => 'integer',
            'base_amount' => 'integer',
            'happy_hour' => 'boolean',
            'counts_toward_limit' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id');
    }

    /** @return BelongsTo<PointTransaction, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
