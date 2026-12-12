<?php

namespace App\Http\Controllers\Preview;

use App\Models\Article;
use App\View\ArticlePage;
use Illuminate\Http\Response;

/**
 * Renders an article of any status for a signed, time-limited preview link,
 * in the real site layout (noindex, no referrer, never cached).
 */
class ArticlePreviewController
{
    public function __invoke(Article $article): Response
    {
        $response = response(view('site.magazine.article', ArticlePage::data($article, preview: true)));

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
