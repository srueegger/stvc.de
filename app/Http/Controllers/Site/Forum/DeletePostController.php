<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\Actions\DeleteOwnPost;
use App\Models\ForumPost;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** DELETE /forum/beitrag/{id}: the author deletes the own last post, back to the thread (or the forum). */
class DeletePostController
{
    public const DELETED_MESSAGE = 'Dein Beitrag ist gelöscht.';

    public function __invoke(Request $request, DeleteOwnPost $delete, string $post): RedirectResponse
    {
        /** @var User $user member middleware */
        $user = $request->user();

        $post = ForumPost::query()->with('thread.forum')->find((int) $post);

        abort_if($post === null || $user->cannot('view', $post), 404);

        $thread = $delete->handle($user, $post);

        $target = $thread->trashed() ? route('forum.show', $thread->forum, false) : $thread->url();

        return redirect()->to($target)->with('status', self::DELETED_MESSAGE);
    }
}
