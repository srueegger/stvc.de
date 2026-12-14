<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Preview\ArticlePreviewController;
use App\Http\Controllers\Site\Account\PointsController;
use App\Http\Controllers\Site\ArchiveIndexController;
use App\Http\Controllers\Site\ArchivePageController;
use App\Http\Controllers\Site\ArchiveSectionController;
use App\Http\Controllers\Site\ArticleController;
use App\Http\Controllers\Site\AuthorController;
use App\Http\Controllers\Site\CharacterController;
use App\Http\Controllers\Site\CharacterIndexController;
use App\Http\Controllers\Site\EpisodeController;
use App\Http\Controllers\Site\Forum\DeletePostController;
use App\Http\Controllers\Site\Forum\ForumController;
use App\Http\Controllers\Site\Forum\ForumIndexController;
use App\Http\Controllers\Site\Forum\ForumSearchController;
use App\Http\Controllers\Site\Forum\PostPermalinkController;
use App\Http\Controllers\Site\Forum\SubscriptionController;
use App\Http\Controllers\Site\Forum\ThreadController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\LeaderboardController;
use App\Http\Controllers\Site\MagazineController;
use App\Http\Controllers\Site\MemberFriendsController;
use App\Http\Controllers\Site\MemberIndexController;
use App\Http\Controllers\Site\MemberProfileController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PollController;
use App\Http\Controllers\Site\SearchController;
use App\Http\Controllers\Site\SeasonController;
use App\Http\Controllers\Site\SeriesController;
use App\Http\Controllers\Site\SeriesGalleryController;
use App\Http\Controllers\Site\SeriesIndexController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\TeamController;
use App\Livewire\Account\AccountSettings;
use App\Livewire\Account\FriendRequests;
use App\Livewire\Account\ProfileSettings;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\RequestReset;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Community\PollEditor;
use App\Livewire\Forum\EditPost;
use App\Livewire\Forum\NewThread;
use App\Livewire\Forum\ReportQueue;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/vorschau/artikel/{article}', ArticlePreviewController::class)
    ->middleware('signed')
    ->name('preview.article');

Route::get('/serien', SeriesIndexController::class)->name('series.index');
Route::get('/serien/{series}', SeriesController::class)
    ->where('series', '[a-z0-9-]+')
    ->name('series.show');
Route::get('/serien/{series}/galerie', SeriesGalleryController::class)
    ->where('series', '[a-z0-9-]+')
    ->name('series.gallery');
Route::get('/serien/{series}/charaktere', CharacterIndexController::class)
    ->where('series', '[a-z0-9-]+')
    ->name('series.characters');
Route::get('/serien/{series}/charaktere/{character}', CharacterController::class)
    ->where(['series' => '[a-z0-9-]+', 'character' => '[^/]+'])
    ->name('series.character');
Route::get('/serien/{series}/staffel-{season}', SeasonController::class)
    ->where(['series' => '[a-z0-9-]+', 'season' => '[0-9]+'])
    ->name('series.season');
Route::get('/serien/{series}/staffel-{season}/{episode}', [EpisodeController::class, 'season'])
    ->where(['series' => '[a-z0-9-]+', 'season' => '[0-9]+', 'episode' => '[^/]+'])
    ->name('series.episode');
Route::get('/serien/{series}/{episode}', [EpisodeController::class, 'film'])
    ->where(['series' => '[a-z0-9-]+', 'episode' => '(?!charaktere$|galerie$)[^/]+'])
    ->name('series.film');

Route::get('/magazin', MagazineController::class)->name('magazine.index');
Route::get('/magazin/{type}', MagazineController::class)
    ->where('type', 'news|kolumnen|rezensionen|specials')
    ->name('magazine.type');
Route::get('/magazin/{type}/{year}/{slug}', ArticleController::class)
    ->where(['type' => 'news|kolumnen|rezensionen|specials', 'year' => '[0-9]{4}', 'slug' => '[^/]+'])
    ->name('magazine.article');

Route::get('/archiv', ArchiveIndexController::class)->name('archive.index');
Route::get('/archiv/{section}', ArchiveSectionController::class)
    ->where('section', '[a-z0-9-]+')
    ->name('archive.section');
Route::get('/archiv/{section}/{page}', ArchivePageController::class)
    ->where(['section' => '[a-z0-9-]+', 'page' => '[^/]+'])
    ->name('archive.page');

Route::redirect('/autoren', '/team', 301);
Route::get('/autoren/{author}', AuthorController::class)
    ->where('author', '[^/]+')
    ->name('author.show');
Route::get('/team', TeamController::class)->name('team');

Route::get('/suche', SearchController::class)->name('search');

// Mitglieder: Anmelden, Registrieren, Konto zurueckholen, E-Mail bestaetigen (Gruppe "member" = auth + verified, bootstrap/app.php).
// Bestaetigen und erneut senden gehen ohne Anmeldung (Ruling P7); die Signatur prueft der Controller.
Route::middleware('guest')->group(function () {
    Route::get('/anmelden', Login::class)->name('login');
    Route::get('/registrieren', Register::class)->name('register');
    // Eine Seite fuer "Konto zurueckholen" und "Passwort vergessen" (Task 4).
    Route::get('/konto-zurueckholen', RequestReset::class)->name('password.request');
    Route::get('/passwort-zuruecksetzen/{token}', ResetPassword::class)
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:10,1')
        ->name('password.reset');
});
Route::post('/abmelden', LogoutController::class)->name('logout');
Route::get('/email-bestaetigen', [VerifyEmailController::class, 'notice'])->name('verification.notice');
Route::get('/email-bestaetigen/{id}/{hash}', [VerifyEmailController::class, 'verify'])
    ->middleware('throttle:6,1')
    ->where(['id' => '[0-9]+', 'hash' => '[0-9a-f]+'])
    ->name('verification.verify');
Route::post('/email-bestaetigen/senden', [VerifyEmailController::class, 'send'])
    ->middleware('throttle:6,1')
    ->name('verification.send');

// Eigenes Konto: Uebersicht, Profil bearbeiten, Einstellungen (E-Mail, Passwort, Konto loeschen).
Route::middleware('member')->prefix('konto')->group(function () {
    Route::get('/', [AccountController::class, 'show'])->name('account.show');
    Route::get('/profil', ProfileSettings::class)->name('account.profile');
    Route::get('/punkte', PointsController::class)->name('account.points');
    Route::get('/freunde', FriendRequests::class)->name('account.friends');
    Route::get('/einstellungen', AccountSettings::class)->name('account.settings');
    Route::get('/email-bestaetigen', [AccountController::class, 'confirmEmail'])
        ->middleware('throttle:6,1')
        ->name('account.email.confirm');
});

// Mitgliederliste und Profile (oeffentlich). Der Nickname steht rawurlencoded im Pfad und darf
// jedes Zeichen enthalten (auch "/" aus Altdaten); spaetere Unterseiten eines Profils muessen
// deshalb vor members.show registriert werden.
Route::get('/mitglieder', MemberIndexController::class)->name('members.index');
// Die Rangliste steht vor dem Profil: ein Mitglied namens "rangliste" bleibt nur ueber den Nicknamen mit anderer Schreibweise erreichbar.
Route::get('/mitglieder/rangliste', LeaderboardController::class)->name('members.leaderboard');
Route::get('/mitglieder/{nickname}/freunde', MemberFriendsController::class)
    ->where('nickname', '.+')
    ->name('members.friends');
Route::get('/mitglieder/{nickname}/umfragen', [PollController::class, 'archive'])
    ->where('nickname', '.+')
    ->name('members.polls');
Route::get('/mitglieder/{nickname}', MemberProfileController::class)
    ->where('nickname', '.+')
    ->name('members.show');

// Community-Umfragen: schreibende Routen (Mitglieder) vor /umfragen/{poll}, damit "neu" nie als Nummer gilt.
Route::middleware('member')->prefix('umfragen')->group(function () {
    Route::get('/neu', PollEditor::class)->name('polls.create');
    Route::get('/{poll}/bearbeiten', PollEditor::class)
        ->where('poll', '[0-9]+')
        ->name('polls.edit');
    Route::delete('/{poll}', [PollController::class, 'destroy'])
        ->where('poll', '[0-9]+')
        ->name('polls.destroy');
});

// Community-Umfragen (lesen): die aktuellen Umfragen aller Mitglieder, eine Umfrage mit Kommentaren.
Route::get('/umfragen', [PollController::class, 'index'])->name('polls.index');
Route::get('/umfragen/{poll}', [PollController::class, 'show'])
    ->where('poll', '[0-9]+')
    ->name('polls.show');

// Forum schreiben (Mitglieder). Antworten steht als Formular unter der letzten Seite des Themas.
Route::middleware('member')->prefix('forum')->group(function () {
    Route::get('/beitrag/{post}/bearbeiten', EditPost::class)
        ->where('post', '[0-9]+')
        ->name('forum.posts.edit');
    Route::delete('/beitrag/{post}', DeletePostController::class)
        ->where('post', '[0-9]+')
        ->name('forum.posts.destroy');
    // Meldeliste: nur wer mindestens ein Forum moderiert (sonst 403, prueft die Komponente).
    Route::get('/moderation/meldungen', ReportQueue::class)->name('forum.moderation.reports');
    Route::get('/abos', [SubscriptionController::class, 'index'])->name('forum.subscriptions');
    Route::post('/gelesen', [SubscriptionController::class, 'readAll'])->name('forum.read-all');
    Route::post('/thema/{thread}/abo', [SubscriptionController::class, 'store'])
        ->where('thread', '[0-9]+')
        ->name('forum.subscribe');
    Route::delete('/thema/{thread}/abo', [SubscriptionController::class, 'destroy'])
        ->where('thread', '[0-9]+');
    Route::get('/{forum:slug}/neues-thema', NewThread::class)
        ->where('forum', '[a-z0-9-]+')
        ->name('forum.threads.create');
});

// Forum (lesen). Die festen Unterpfade stehen vor /forum/{forum:slug}.
Route::prefix('forum')->group(function () {
    Route::get('/', ForumIndexController::class)->name('forum.index');
    Route::get('/suche', ForumSearchController::class)->name('forum.search');
    Route::get('/thema/{thread}-{slug?}', ThreadController::class)
        ->where(['thread' => '[0-9]+', 'slug' => '[^/]*'])
        ->name('forum.thread');
    // Abbestell-Link der Antwort-Mail: ohne Anmeldung, signiert, ohne Ablauf.
    Route::get('/abo/{subscription}/abbestellen', [SubscriptionController::class, 'unsubscribe'])
        ->where('subscription', '[0-9]+')
        ->middleware('signed')
        ->name('forum.unsubscribe');
    Route::get('/beitrag/{post}', PostPermalinkController::class)
        ->where('post', '[0-9]+')
        ->name('forum.post');
    Route::get('/{forum:slug}', ForumController::class)
        ->where('forum', '[a-z0-9-]+')
        ->name('forum.show');
});

Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

// Muss die letzte Route bleiben: faengt alle Einzelsegment-Pfade ausser den reservierten ab.
Route::get('/{page}', PageController::class)
    ->where('page', '(?!(?:'.implode('|', Page::RESERVED_SLUGS).')$)[a-z0-9-]+')
    ->name('pages.show');
