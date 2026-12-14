<?php

namespace App\Community\Friends\Listeners;

use App\Community\Friends\Friendships;
use App\Members\Events\MemberAnonymized;

/** A deleted account leaves no friendships; synchronous inside the transaction of AnonymizeMember. */
final class RemoveFriendshipsOfMember
{
    public function __construct(private readonly Friendships $friendships) {}

    public function handle(MemberAnonymized $event): void
    {
        $this->friendships->removeAllOf($event->user);
    }
}
