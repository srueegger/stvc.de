<?php

namespace App\Models;

use App\Models\Concerns\HasForumAuthor;
use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\PollFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Poll of a forum thread (`thread_id` set) or of a member (community poll). The author columns follow
 * HasForumAuthor (author relation on `user_id`, plus author_hidden and author_name).
 */
class Poll extends Model implements LegacyMapped
{
    /** @use HasFactory<PollFactory> */
    use HasFactory, HasForumAuthor, HasLegacyId, SoftDeletes;

    protected $fillable = [
        'thread_id', 'user_id', 'author_name', 'author_hidden', 'title', 'voters_public',
        'closes_at', 'votes_count', 'is_legacy',
    ];

    protected $attributes = [
        'author_hidden' => false,
        'voters_public' => false,
        'votes_count' => 0,
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'author_hidden' => 'boolean',
            'voters_public' => 'boolean',
            'closes_at' => 'datetime',
            'votes_count' => 'integer',
            'is_legacy' => 'boolean',
        ];
    }

    /** Forum polls end 7 days after creation or when the thread is closed. */
    public function isForumPoll(): bool
    {
        return $this->thread_id !== null;
    }

    /**
     * Voting is possible. Forum poll: `closes_at` lies ahead and the thread is neither closed nor
     * deleted. Community poll (no thread): it is the newest poll of its author (members and polls
     * without thread only; polls of unknown authors are never open).
     */
    public function isOpen(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        if ($this->isForumPoll()) {
            $thread = $this->thread;

            return $this->closes_at !== null && $this->closes_at->isFuture()
                && $thread !== null && ! $thread->trashed() && ! $thread->is_closed;
        }

        // Polls of unknown, anonymized or not yet reclaimed authors are never open (no voting, no comments).
        $author = $this->user_id === null ? null : $this->author;

        if ($author === null || $author->isAnonymized() || $author->isLegacyUnclaimed()) {
            return false;
        }

        return ! self::query()
            ->where('user_id', $this->user_id)
            ->whereNull('thread_id')
            ->where(function ($query): void {
                $query->where('created_at', '>', $this->created_at)
                    ->orWhere(fn ($same) => $same->where('created_at', $this->created_at)->where('id', '>', $this->id));
            })
            ->exists();
    }

    /** Relative URL of the community poll page. */
    public function url(): string
    {
        return '/umfragen/'.$this->id;
    }

    /**
     * Community polls that are the newest of their author (not deleted) and may be listed: the author
     * is a known member (not anonymized, not an unreclaimed legacy account) and has not hidden the authorship.
     *
     * @param  Builder<Poll>  $query
     */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->whereNull('polls.thread_id')
            ->where('polls.author_hidden', false)
            ->whereHas('author', fn (Builder $author) => $author
                ->whereNull('anonymized_at')
                ->where(fn (Builder $claimed) => $claimed->where('is_legacy', false)->orWhereNotNull('claimed_at')))
            ->whereNotExists(fn ($newer) => $newer->from('polls as newer')
                ->whereColumn('newer.user_id', 'polls.user_id')
                ->whereNull('newer.thread_id')
                ->whereNull('newer.deleted_at')
                ->where(fn ($later) => $later
                    ->whereColumn('newer.created_at', '>', 'polls.created_at')
                    ->orWhere(fn ($same) => $same->whereColumn('newer.created_at', 'polls.created_at')->whereColumn('newer.id', '>', 'polls.id'))));
    }

    /** @return BelongsTo<ForumThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<PollOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<PollVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    /** @return HasMany<PollComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(PollComment::class);
    }
}
