<?php

namespace App\Models;

use App\Forum\ForumAccess;
use Database\Factories\ForumFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Forum extends Model
{
    /** @use HasFactory<ForumFactory> */
    use HasFactory;

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'position', 'points_per_post',
        'polls_allowed', 'access', 'locally_modified_at', 'is_legacy',
    ];

    protected $attributes = [
        'position' => 0,
        'points_per_post' => 50,
        'polls_allowed' => false,
        'access' => 'all',
        'threads_count' => 0,
        'posts_count' => 0,
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'points_per_post' => 'integer',
            'polls_allowed' => 'boolean',
            'access' => ForumAccess::class,
            'threads_count' => 'integer',
            'posts_count' => 'integer',
            'last_post_id' => 'integer',
            'locally_modified_at' => 'datetime',
            'is_legacy' => 'boolean',
        ];
    }

    /**
     * Forums the viewer may see: `all` for everyone (guests included); `moderators` for
     * admins, global moderators and the moderators of that forum; `admins` for admins only.
     * Roles and assignments count only for verified members, assignments only once confirmed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $access = $query->qualifyColumn('access');

        if ($viewer?->isForumAdmin()) {
            return;
        }

        if ($viewer?->isGlobalForumModerator()) {
            $query->whereIn($access, [ForumAccess::All->value, ForumAccess::Moderators->value]);

            return;
        }

        if ($viewer === null || ! $viewer->isVerifiedMember()) {
            $query->where($access, ForumAccess::All->value);

            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where($access, ForumAccess::All->value)
            ->orWhere(fn (Builder $q) => $q
                ->where($access, ForumAccess::Moderators->value)
                ->whereHas('confirmedModerators', fn (Builder $m) => $m->whereKey($viewer->id))));
    }

    public function isVisibleTo(?User $viewer): bool
    {
        return match ($this->access) {
            ForumAccess::All => true,
            ForumAccess::Moderators => $this->isModeratedBy($viewer),
            ForumAccess::Admins => $viewer?->isForumAdmin() ?? false,
        };
    }

    /**
     * Forums the member moderates and sees: all visible ones for admins and global moderators,
     * otherwise the confirmed assignments (verified members only); same rule as isModeratedBy().
     *
     * @param  Builder<self>  $query
     */
    public function scopeModeratedBy(Builder $query, User $user): void
    {
        if (! $user->isVerifiedMember()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->visibleTo($user);

        if (! $user->isForumAdmin() && ! $user->isGlobalForumModerator()) {
            $query->whereHas('confirmedModerators', fn (Builder $m) => $m->whereKey($user->id));
        }
    }

    /** Admins, global moderators and the confirmed moderators of this forum (verified members only). */
    public function isModeratedBy(?User $user): bool
    {
        if ($user === null || ! $user->isVerifiedMember()) {
            return false;
        }

        return $user->isForumAdmin()
            || $user->isGlobalForumModerator()
            || $this->confirmedModerators()->whereKey($user->id)->exists();
    }

    /** @return BelongsTo<ForumCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ForumCategory::class, 'category_id');
    }

    /** @return HasMany<ForumThread, $this> */
    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class);
    }

    /**
     * All moderator assignments, pending ones included: those from the legacy import stay
     * pending (confirmed_at null, no rights) until an admin confirms them.
     *
     * @return BelongsToMany<User, $this>
     */
    public function moderators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'forum_moderator')->withPivot('confirmed_at');
    }

    /**
     * Assignments that grant rights: confirmed by an admin.
     *
     * @return BelongsToMany<User, $this>
     */
    public function confirmedModerators(): BelongsToMany
    {
        return $this->moderators()->wherePivotNotNull('confirmed_at');
    }

    /**
     * Assignments from the legacy import an admin has not confirmed yet.
     *
     * @return BelongsToMany<User, $this>
     */
    public function pendingModerators(): BelongsToMany
    {
        return $this->moderators()->wherePivotNull('confirmed_at');
    }

    /**
     * The admin's choice of moderators (backend): these are confirmed (a pending assignment
     * among them too), other confirmed ones removed. Pending assignments not chosen stay pending.
     *
     * @param  array<int|string>  $userIds
     */
    public function setConfirmedModerators(array $userIds): void
    {
        $ids = array_values(array_unique(array_map(intval(...), $userIds)));
        $now = now();

        DB::transaction(function () use ($ids, $now): void {
            $this->confirmedModerators()->newPivotQuery()->whereNotIn('user_id', $ids)->delete();
            $this->pendingModerators()->newPivotQuery()->whereIn('user_id', $ids)->update(['confirmed_at' => $now]);

            $assigned = $this->moderators()->newPivotQuery()->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
            $this->moderators()->attach(array_values(array_diff($ids, $assigned)), ['confirmed_at' => $now]);
        });
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }
}
