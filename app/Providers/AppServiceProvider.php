<?php

namespace App\Providers;

use App\Observers\ContentCacheObserver;
use App\Routing\ContentResolver;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ContentResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('pagination.site');

        // Seiten-Cache: jede Aenderung an oeffentlichen Inhalten (und deren Medien) erhoeht die Inhaltsversion.
        foreach ([...ContentCacheObserver::MODELS, Media::class] as $model) {
            $model::observe(ContentCacheObserver::class);
        }

        // Absolute Adressen (Canonical, Sitemap, robots.txt) nie aus dem Host-Header ableiten.
        $appUrl = (string) config('app.url');
        if ($appUrl !== '') {
            URL::forceRootUrl($appUrl);
            if (str_starts_with($appUrl, 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Seitenlinks der Pagination ebenso: paginate() nutzt sonst $request->url() mit dem Host-Header.
        Paginator::currentPathResolver(fn (): string => url()->current());
    }
}
