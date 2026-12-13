<?php

namespace App\Forum\Events;

use App\Models\ForumPost;
use Illuminate\Foundation\Events\Dispatchable;

/** A member wrote a new post (also the first post of a new thread). Notifications (task 10) and points (2c) listen. */
class ForumPostCreated
{
    use Dispatchable;

    public function __construct(public readonly ForumPost $post) {}
}
