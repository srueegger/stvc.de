<?php

namespace App\Forum\Events;

use App\Models\ForumPost;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A post was soft-deleted, by $by (null: by the system). Points (2c) listen. */
class ForumPostDeleted
{
    use Dispatchable;

    public function __construct(public readonly ForumPost $post, public readonly ?User $by) {}
}
