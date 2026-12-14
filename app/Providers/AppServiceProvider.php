<?php

namespace App\Providers;

use App\Forum\Events\ForumPostCreated;
use App\Forum\Events\ForumPostDeleted;
use App\Forum\Listeners\HandleMemberAnonymized;
use App\Forum\Listeners\NotifySubscribers;
use App\Members\Events\MemberAnonymized;
use App\Members\Listeners\RemoveCommunityTies;
use App\Observers\ContentCacheObserver;
use App\Points\Listeners\AwardForumPostPoints;
use App\Points\Listeners\ReverseForumPostPoints;
use App\Routing\ContentResolver;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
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

        // Benutzer-Provider ohne anonymisierte Konten (config/auth.php): AnonymizeMember leert das
        // Passwort, und AuthenticateSession ueberspringt Konten ohne Passwort. Erst hier enden
        // deshalb alle Sessions eines geloeschten Kontos, auch mit Redis als Session-Treiber.
        Auth::provider('members', function (Application $app, array $config): EloquentUserProvider {
            return (new EloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(fn (Builder $query) => $query->whereNull('anonymized_at'));
        });

        // Forum: Abonnenten per Mail benachrichtigen (gebuendelt, Task 10).
        Event::listen(ForumPostCreated::class, NotifySubscribers::class);
        // Punkte: Forenbeitraege buchen und beim Loeschen zurueckbuchen (nach dem Commit).
        Event::listen(ForumPostCreated::class, AwardForumPostPoints::class);
        Event::listen(ForumPostDeleted::class, ReverseForumPostPoints::class);
        // Forum: Abos, Lesemarkierungen, offene Meldungen und Moderatorzuordnungen eines
        // geloeschten Kontos entfernen (in der Transaktion von AnonymizeMember, Task 12).
        Event::listen(MemberAnonymized::class, HandleMemberAnonymized::class);
        // Freundschaften, Bewertungen, Umfragestimmen und -kommentare gehen mit dem Konto, der Stand
        // der Betroffenen wird neu berechnet.
        Event::listen(MemberAnonymized::class, RemoveCommunityTies::class);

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
