<?php

namespace App\Forum;

/**
 * Who may see a forum (Forum::isVisibleTo): everyone including guests, only the
 * moderators of the forum (plus admins and global moderators), or only admins.
 */
enum ForumAccess: string
{
    case All = 'all';
    case Moderators = 'moderators';
    case Admins = 'admins';
}
