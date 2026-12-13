<?php

namespace App\Models\Concerns;

use App\Models\ForumPost;
use App\Models\User;

/**
 * Author display of forum threads and posts (columns author_id, author_name, author_hidden
 * and the relation author). The model must load `author` to avoid one query per row.
 */
trait HasForumAuthor
{
    /**
     * Name shown as author: hidden authorship, anonymized account, member nickname,
     * or the guest name of an entry without account.
     */
    public function authorLabel(): string
    {
        if ($this->author_hidden) {
            return ForumPost::HIDDEN_AUTHOR_LABEL;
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
}
