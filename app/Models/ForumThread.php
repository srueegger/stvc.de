<?php

namespace App\Models;

use App\Models\Concerns\HasForumAuthor;
use Database\Factories\ForumThreadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForumThread extends Model
{
    /** @use HasFactory<ForumThreadFactory> */
    use HasFactory, HasForumAuthor, SoftDeletes;

    /** Upper bound of merge hops finalTarget() follows (guards against cycles). */
    public const MAX_MERGE_HOPS = 10;

    /** Longest slug in thread URLs; longer titles are cut at a word boundary. */
    public const SLUG_MAX_LENGTH = 80;

    protected $fillable = [
        'forum_id', 'title', 'description', 'author_id', 'author_name', 'author_hidden',
        'is_closed', 'is_pinned', 'points_per_post', 'merged_into_id', 'locally_modified_at',
        'is_legacy', 'legacy_hash',
    ];

    protected $attributes = [
        'author_hidden' => false,
        'is_closed' => false,
        'is_pinned' => false,
        'views' => 0,
        'posts_count' => 0,
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'author_hidden' => 'boolean',
            'is_closed' => 'boolean',
            'is_pinned' => 'boolean',
            'points_per_post' => 'integer',
            'views' => 'integer',
            'posts_count' => 'integer',
            'last_post_id' => 'integer',
            'last_posted_at' => 'datetime',
            'merged_into_id' => 'integer',
            'locally_modified_at' => 'datetime',
            'is_legacy' => 'boolean',
        ];
    }

    /**
     * Threads shown in lists: not deleted and not merged into another thread.
     *
     * @param  Builder<self>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deleted_at'))
            ->whereNull($query->qualifyColumn('merged_into_id'));
    }

    public function effectivePointsPerPost(): int
    {
        return $this->points_per_post ?? $this->forum->points_per_post;
    }

    /** Relative URL, e.g. /forum/thema/12-titel; ?page= only from page 2 on. */
    public function url(?int $page = null): string
    {
        $url = '/forum/thema/'.$this->id.'-'.$this->slug();

        return $page !== null && $page > 1 ? $url.'?page='.$page : $url;
    }

    /** Canonical slug of the title, at most SLUG_MAX_LENGTH characters, cut at a word boundary. */
    public function slug(): string
    {
        $slug = Str::slug($this->title);

        if (strlen($slug) > self::SLUG_MAX_LENGTH) {
            // One character more: a hyphen right after the limit keeps the last word whole.
            $cut = substr($slug, 0, self::SLUG_MAX_LENGTH + 1);
            $hyphen = strrpos($cut, '-');
            $slug = $hyphen !== false && $hyphen > 0 ? substr($cut, 0, $hyphen) : substr($slug, 0, self::SLUG_MAX_LENGTH);
        }

        return $slug === '' ? 'thema' : $slug;
    }

    /**
     * The thread this one was (transitively) merged into, or itself. Follows at most
     * MAX_MERGE_HOPS hops and stops at a cycle or a missing target.
     */
    public function finalTarget(): self
    {
        $current = $this;
        $seen = [$current->id => true];

        for ($hop = 0; $hop < self::MAX_MERGE_HOPS && $current->merged_into_id !== null; $hop++) {
            $next = self::withTrashed()->find($current->merged_into_id);

            if ($next === null || isset($seen[$next->id])) {
                break;
            }

            $seen[$next->id] = true;
            $current = $next;
        }

        return $current;
    }

    /**
     * Brings the search index of all posts of this thread up to date (deleted ones included):
     * searchable ones are written, the others removed. For changes that reach the posts
     * through the thread or bulk updates (move, merge, rename, delete), which fire no model
     * events. Runs after the commit, like Scout's own syncing (scout.after_commit).
     */
    public function syncPostsToSearch(): void
    {
        $threadId = $this->id;

        DB::afterCommit(function () use ($threadId): void {
            ForumPost::withTrashed()->where('thread_id', $threadId)->with('thread')
                ->chunkById((int) config('scout.chunk.searchable', 500), function (Collection $posts): void {
                    [$searchable, $unsearchable] = $posts->partition(fn (ForumPost $post): bool => $post->shouldBeSearchable());
                    $searchable->searchable();
                    $unsearchable->unsearchable();
                });
        });
    }

    /** The opening post: the oldest post that is not deleted (hidden ones included). */
    public function firstPost(): ?ForumPost
    {
        return $this->posts()->orderBy('created_at')->orderBy('id')->first();
    }

    /** @return BelongsTo<Forum, $this> */
    public function forum(): BelongsTo
    {
        return $this->belongsTo(Forum::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return HasMany<ForumPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(ForumPost::class, 'thread_id');
    }

    /** @return HasOne<Poll, $this> */
    public function poll(): HasOne
    {
        return $this->hasOne(Poll::class, 'thread_id');
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }

    /** @return BelongsTo<self, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }
}
