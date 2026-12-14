<?php

namespace App\Models;

use App\Community\Friends\FriendLevel;
use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\FriendshipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One friendship per pair of members (user_id < friend_id). Level 0 is an open first request,
 * level 1 to 5 a confirmed friendship; pending_by_id is who asked for the current step.
 */
class Friendship extends Model implements LegacyMapped
{
    /** @use HasFactory<FriendshipFactory> */
    use HasFactory, HasLegacyId;

    /** Imported once, never updated; the mapping outlives a delete (tombstone). */
    public static function keepsLegacyIdsOnDelete(): bool
    {
        return true;
    }

    protected $fillable = ['user_id', 'friend_id', 'level', 'pending_by_id', 'requested_at', 'confirmed_at', 'is_legacy'];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'requested_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'is_legacy' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function friend(): BelongsTo
    {
        return $this->belongsTo(User::class, 'friend_id');
    }

    /**
     * @param  Builder<Friendship>  $query
     * @return Builder<Friendship>
     */
    public function scopeInvolving(Builder $query, User|int $user): Builder
    {
        $id = $user instanceof User ? $user->id : $user;

        return $query->where(fn (Builder $q) => $q->where('user_id', $id)->orWhere('friend_id', $id));
    }

    public function involves(User $user): bool
    {
        return $this->user_id === $user->id || $this->friend_id === $user->id;
    }

    public function otherId(User $user): int
    {
        return $this->user_id === $user->id ? $this->friend_id : $this->user_id;
    }

    public function other(User $user): User
    {
        return $this->user_id === $user->id ? $this->friend : $this->user;
    }

    public function isConfirmed(): bool
    {
        return $this->level >= 1;
    }

    public function friendLevel(): ?FriendLevel
    {
        return FriendLevel::tryFrom($this->level);
    }

    public function isPending(): bool
    {
        return $this->pending_by_id !== null;
    }
}
