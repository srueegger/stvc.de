<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

/**
 * Comment moderation: chefredaktion/admin only. Comments are never created
 * in the backend and only is_hidden may change (update); deletion is soft
 * and can be undone, permanent deletion is not offered.
 */
class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function view(User $user, Comment $comment): bool
    {
        return $user->isEditor();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Comment $comment): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $user->isEditor();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function restore(User $user, Comment $comment): bool
    {
        return $user->isEditor();
    }

    public function restoreAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function forceDelete(User $user, Comment $comment): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
