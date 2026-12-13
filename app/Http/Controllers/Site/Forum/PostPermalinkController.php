<?php

namespace App\Http\Controllers\Site\Forum;

use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * /forum/beitrag/{id}: to the thread page that contains the post, with its anchor; a merged
 * post leads to the post it went into.
 */
class PostPermalinkController
{
    public function __invoke(Request $request, string $post): RedirectResponse
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        $post = ForumPost::forPermalink((int) $post);

        abort_if($post === null || Gate::forUser($viewer)->denies('view', $post), 404);

        /** @var ForumThread $thread policy view: the thread exists */
        $thread = $post->thread;
        $moderator = $viewer !== null && $thread->forum->isModeratedBy($viewer);

        // The position counts only posts the viewer sees on the thread page (same order).
        $before = $thread->posts()
            ->when(! $moderator, fn (Builder $q) => $q->where('is_hidden', false))
            ->where(fn (Builder $q) => $q
                ->where('created_at', '<', $post->created_at)
                ->orWhere(fn (Builder $q) => $q->where('created_at', $post->created_at)->where('id', '<', $post->id)))
            ->count();

        $page = intdiv($before, (int) config('stvc.forum.posts_per_page')) + 1;

        return redirect()->to($thread->url($page).'#beitrag-'.$post->id, 302);
    }
}
