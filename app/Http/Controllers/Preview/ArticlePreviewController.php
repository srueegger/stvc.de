<?php

namespace App\Http\Controllers\Preview;

use App\Models\Article;
use Illuminate\Contracts\View\View;

/**
 * Renders an article of any status for a signed, time-limited preview link.
 * Placeholder layout; the real frontend template follows in a later plan.
 */
class ArticlePreviewController
{
    public function __invoke(Article $article): View
    {
        return view('preview.article', ['article' => $article]);
    }
}
