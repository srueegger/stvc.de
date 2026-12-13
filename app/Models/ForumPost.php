<?php

namespace App\Models;

use App\Casts\ForumHtmlCast;
use App\Models\Concerns\HasForumAuthor;
use App\Support\PlainText;
use Database\Factories\ForumPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

/**
 * Search index (forum_posts): only visible posts of listed threads, without author (the index
 * stores no nicknames, so anonymization never has to touch it). Scout's model observer keeps
 * single posts in sync; changes to a whole thread (move, merge, rename, delete) go through
 * ForumThread::syncPostsToSearch(), as those use bulk updates on the posts.
 */
class ForumPost extends Model
{
    /** @use HasFactory<ForumPostFactory> */
    use HasFactory, HasForumAuthor, Searchable, SoftDeletes;

    /** Shown instead of the nickname when the member hid the authorship of the post. */
    public const HIDDEN_AUTHOR_LABEL = 'Anonymes Mitglied';

    protected $fillable = [
        'thread_id', 'author_id', 'author_name', 'author_hidden', 'subject', 'body',
        'is_hidden', 'edited_at', 'edited_by_id', 'locally_modified_at', 'is_legacy', 'legacy_hash',
    ];

    protected $attributes = [
        'author_hidden' => false,
        'is_hidden' => false,
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'body' => ForumHtmlCast::class,
            'author_hidden' => 'boolean',
            'is_hidden' => 'boolean',
            'edited_at' => 'datetime',
            'locally_modified_at' => 'datetime',
            'is_legacy' => 'boolean',
            'merged_into_post_id' => 'integer',
        ];
    }

    /**
     * Posts the viewer may see: in a thread that is not deleted, in a forum visible to the
     * viewer; hidden posts only for moderators of that forum.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $query->whereHas('thread', fn (Builder $thread) => $thread
            ->whereHas('forum', fn (Builder $forum) => $forum->visibleTo($viewer)));

        if ($viewer?->isForumAdmin() || $viewer?->isGlobalForumModerator()) {
            return;
        }

        $hidden = $query->qualifyColumn('is_hidden');

        if ($viewer === null || ! $viewer->isVerifiedMember()) {
            $query->where($hidden, false);

            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where($hidden, false)
            ->orWhereHas('thread.forum.confirmedModerators', fn (Builder $m) => $m->whereKey($viewer->id)));
    }

    public function searchableAs(): string
    {
        return 'forum_posts';
    }

    /** Not hidden, not deleted, in a listed thread (not deleted, not merged). */
    public function shouldBeSearchable(): bool
    {
        $thread = $this->thread;

        return ! $this->is_hidden
            && ! $this->trashed()
            && $thread !== null
            && ! $thread->trashed()
            && $thread->merged_into_id === null;
    }

    /**
     * Thread title and plain text of the body; forum_id for the visibility filter. No author.
     *
     * @return array{id: int, thread_id: int, forum_id: int|null, title: string|null, text: string, created_at: int|null}
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'thread_id' => $this->thread_id,
            'forum_id' => $this->thread?->forum_id,
            'title' => $this->thread?->title,
            'text' => PlainText::from((string) $this->body),
            'created_at' => $this->created_at?->getTimestamp(),
        ];
    }

    /**
     * Eager-loads the thread for scout:import (title and forum without N+1).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('thread');
    }

    /**
     * Soft-deletes the post unless it is already deleted: locks the row and checks again, so
     * racing calls (or a stale model) delete it only once. Call inside a transaction. Returns
     * whether this call deleted the post (only then may ForumPostDeleted fire).
     *
     * @param  array<string, mixed>  $attributes  saved together with the deletion
     */
    public function deleteOnce(array $attributes = []): bool
    {
        if (! static::query()->whereKey($this->getKey())->lockForUpdate()->exists()) {
            return false;
        }

        if ($attributes !== []) {
            $this->forceFill($attributes)->save();
        }

        return (bool) $this->delete();
    }

    /**
     * The post a permalink shows: the post itself, or for a post merged into another one the
     * post it went into (over several merges, too). Deleted, hidden and invisible posts are
     * the caller's business (policy view).
     */
    public static function forPermalink(int $id): ?self
    {
        $post = static::withTrashed()->with('thread.forum')->find($id);
        $seen = [];

        while ($post !== null && $post->trashed() && $post->merged_into_post_id !== null && ! isset($seen[$post->id])) {
            $seen[$post->id] = true;
            $post = static::withTrashed()->with('thread.forum')->find($post->merged_into_post_id);
        }

        return $post;
    }

    /** Relative permalink; the route resolves it to the thread page and anchor. */
    public function url(): string
    {
        return '/forum/beitrag/'.$this->id;
    }

    /** @return BelongsTo<ForumThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by_id');
    }

    /** @return HasMany<ForumReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ForumReport::class, 'post_id');
    }
}
