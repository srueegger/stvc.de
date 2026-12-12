<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\ArticlePage;
use Illuminate\Contracts\View\View;

class ArticleController
{
    public function __invoke(string $type, int $year, string $slug, ContentResolver $content): View
    {
        $articleType = ContentUrl::typeFromSegment($type);
        abort_if($articleType === null, 404);

        $article = $content->article($articleType, $year, $slug);
        abort_if($article === null || ! $content->isPublic($article), 404);

        return view('site.magazine.article', ArticlePage::data($article));
    }
}
