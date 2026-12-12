<?php

namespace App\Http\Controllers\Site;

use App\Models\Article;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class AuthorController
{
    public function __invoke(string $author, ContentResolver $content): View
    {
        $model = $content->author($author);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $perPage = max(1, (int) config('stvc.per_page.author'));

        $articles = Article::query()->published()
            ->whereHas('authors', fn ($q) => $q->whereKey($model->getKey()))
            ->with('media')
            ->reorder()->orderByDesc('published_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString()->onEachSide(1);

        abort_if($articles->currentPage() > max(1, $articles->lastPage()), 404);

        $model->load('media');
        $name = $model->display_name;
        $description = $model->is_public_profile ? Excerpt::from($model->bio, 160) : null;

        return view('site.authors.show', [
            'author' => $model,
            'articles' => $articles,
            'meta' => new PageMeta(
                title: $name,
                description: $description ?? "Artikel von {$name}.",
                index: $articles->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Team', 'url' => ContentUrl::overview('team')],
                    ['label' => $name, 'url' => null],
                ],
            ),
        ]);
    }
}
