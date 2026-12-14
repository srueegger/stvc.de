<?php

namespace App\Models;

use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\MemberRatingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rating (1 to 10) with a mandatory opinion of one member for another; one per pair, changeable. */
class MemberRating extends Model implements LegacyMapped
{
    /** @use HasFactory<MemberRatingFactory> */
    use HasFactory, HasLegacyId;

    /** Imported once, never updated; the mapping outlives a delete (tombstone). */
    public static function keepsLegacyIdsOnDelete(): bool
    {
        return true;
    }

    protected $fillable = ['rated_id', 'rater_id', 'rater_name', 'score', 'opinion', 'is_legacy'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'is_legacy' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function rated(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rated_id');
    }

    /** @return BelongsTo<User, $this> */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rater_id');
    }
}
