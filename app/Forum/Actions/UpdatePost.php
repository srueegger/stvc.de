<?php

namespace App\Forum\Actions;

use App\Models\ForumPost;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The author edits the own post; the import never overwrites it afterwards (locally_modified_at). */
class UpdatePost
{
    /**
     * @throws ValidationException
     */
    public function handle(User $editor, ForumPost $post, ?string $body): ForumPost
    {
        Gate::forUser($editor)->authorize('update', $post);

        $post->forceFill([
            'body' => PostBody::clean($body),
            'edited_at' => now(),
            'edited_by_id' => $editor->id,
            'locally_modified_at' => now(),
        ])->save();

        return $post;
    }
}
