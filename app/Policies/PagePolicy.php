<?php

namespace App\Policies;

use App\Models\Page;
use App\Models\User;

/**
 * Stand-alone pages carry legal texts: chefredaktion/admin only. System pages
 * (Page::SYSTEM_SLUGS) cannot be deleted.
 */
class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function view(User $user, Page $page): bool
    {
        return $user->isEditor();
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Page $page): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Page $page): bool
    {
        return $user->isEditor() && ! $page->isSystemPage();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isEditor();
    }
}
