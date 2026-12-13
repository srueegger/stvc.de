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
     * Roles and assignments count only for verified members.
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
                ->whereHas('moderators', fn (Builder $m) => $m->whereKey($viewer->id))));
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
     * otherwise the assigned ones (verified members only); same rule as isModeratedBy().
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
            $query->whereHas('moderators', fn (Builder $m) => $m->whereKey($user->id));
        }
    }

    /** Admins, global moderators and the moderators assigned to this forum (verified members only). */
    public function isModeratedBy(?User $user): bool
    {
        if ($user === null || ! $user->isVerifiedMember()) {
            return false;
        }

        return $user->isForumAdmin()
            || $user->isGlobalForumModerator()
            || $this->moderators()->whereKey($user->id)->exists();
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

    /** @return BelongsToMany<User, $this> */
    public function moderators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'forum_moderator');
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }
}
