<?php

namespace App\Http\Controllers\Site;

use App\Seo\Sitemap;
use Illuminate\Http\Response;

class SitemapController
{
    public function sitemap(Sitemap $sitemap): Response
    {
        return response(view('site.sitemap', ['entries' => $sitemap->entries()])->render(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Disallow: /admin', 'Disallow: /vorschau', 'Sitemap: '.url('/sitemap.xml')];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
