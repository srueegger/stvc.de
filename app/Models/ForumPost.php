<?php

namespace App\Models;

use App\Casts\ForumHtmlCast;
use Database\Factories\ForumPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumPost extends Model
{
    /** @use HasFactory<ForumPostFactory> */
    use HasFactory, SoftDeletes;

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
            ->orWhereHas('thread.forum.moderators', fn (Builder $m) => $m->whereKey($viewer->id)));
    }

    /** Relative permalink; the route resolves it to the thread page and anchor. */
    public function url(): string
    {
        return '/forum/beitrag/'.$this->id;
    }

    /**
     * Name shown as author: hidden authorship, anonymized account, member nickname,
     * or the guest name of a post without account.
     */
    public function authorLabel(): string
    {
        if ($this->author_hidden) {
            return self::HIDDEN_AUTHOR_LABEL;
        }

        if ($this->author !== null) {
            return $this->author->displayName();
        }

        return $this->author_name ?? User::ANONYMIZED_NAME;
    }

    /** Profile link only for a member author with a public profile. */
    public function authorProfileUrl(): ?string
    {
        if ($this->author_hidden || $this->author === null || ! $this->author->hasPublicProfile()) {
            return null;
        }

        return $this->author->profileUrl();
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
