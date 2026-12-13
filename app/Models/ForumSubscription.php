<?php

namespace App\Models;

use Database\Factories\ForumSubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForumSubscription extends Model
{
    /** @use HasFactory<ForumSubscriptionFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'thread_id', 'notify_by_email', 'notified_at'];

    protected $attributes = [
        'notify_by_email' => false,
    ];

    protected function casts(): array
    {
        return [
            'notify_by_email' => 'boolean',
            'notified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ForumThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'thread_id');
    }
}
