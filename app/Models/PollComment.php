<?php

namespace App\Models;

use Database\Factories\PollCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Comment on a poll (plain text); `user_id` is null for legacy comments of authors without account. */
class PollComment extends Model
{
    /** @use HasFactory<PollCommentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['poll_id', 'user_id', 'author_name', 'body', 'is_legacy'];

    protected function casts(): array
    {
        return ['is_legacy' => 'boolean'];
    }

    /** @return BelongsTo<Poll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
