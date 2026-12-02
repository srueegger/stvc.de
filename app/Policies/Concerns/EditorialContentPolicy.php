<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Publishing\PublicationStatus;
use App\Publishing\Publishable;
use Illuminate\Database\Eloquent\Model;

/**
 * Editorial content with a publication workflow (episodes, characters,
 * articles, archive pages).
 * Whole team may view and create; a redakteur may only edit own drafts and
 * own submissions (in review), never scheduled/published/archived items;
 * chefredaktion/admin have full rights. Only editors may delete.
 */
abstract class EditorialContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isTeamMember();
    }

    public function view(User $user, Model $record): bool
    {
        return $user->isTeamMember();
    }

    public function create(User $user): bool
    {
        return $user->isTeamMember();
    }

    /** @param  Model&Publishable  $record */
    public function update(User $user, Model $record): bool
    {
        if ($user->isEditor()) {
            return true;
        }

        return $user->isTeamMember()
            && in_array($record->status, [PublicationStatus::Draft, PublicationStatus::InReview], true)
            && (int) $record->created_by === $user->id;
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->isEditor();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isEditor();
    }
}
