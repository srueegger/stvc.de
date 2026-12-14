<?php

namespace App\Routing;

use App\Forum\Legacy\LegacyForumUrl;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Fallback before the 404 page: old addresses of the previous site reach a page.
 *
 *   1. stored redirect for the normalized path (incl. all parameters)
 *   2. stored redirect for path + known legacy parameters only (or a directory for index.php & co.)
 *   3. upper-case variant of an existing page => 301 to the lower-case path
 *   3b. old member profiles (/community/profil.stvc?usernickname=…, frameset with
 *      feature=benutzerprofil) => 301 to the profile, unknown members => 302 to the list
 *   3c. old forum addresses below /community/forum (LegacyForumUrl) => 301 to the forum,
 *      thread or post; everything else there, unknown and non-public targets => 302 /forum
 *   4. a page of the new site that exists but is not published (ruling P26, e.g.
 *      /impressum before launch) => 302 to its fallback (home page)
 *   5. real legacy paths only – ending from LEGACY_EXTENSIONS or first segment from
 *      stvc.redirects.legacy_folders (ruling P8 with fix 5): nearest stored ancestor
 *      path, else the overview of the legacy folder, else the home page – always 302
 *
 * Everything else stays 404: paths below new-site prefixes, typos and probes such
 * as /gibt-es-nicht or /wp-admin.
 */
class RedirectResolver
{
    /** Legacy query parameters that select content; all others are ignored. */
    public const KNOWN_PARAMS = ['id', 'ressortnummer', 'rubriknummer'];

    /** File endings of the previous site; index.<ext> falls back to its directory. */
    public const LEGACY_EXTENSIONS = ['php', 'stvc', 'htm', 'html', 'shtml'];

    /** First path segments that belong to the new site (unknown paths there stay 404). */
    public const SITE_PREFIXES = ['serien', 'magazin', 'archiv', 'autoren', 'team', 'suche', 'vorschau', 'admin', 'livewire', 'build', 'storage', 'mitglieder', 'konto', 'anmelden', 'abmelden', 'registrieren', 'konto-zurueckholen', 'passwort-zuruecksetzen', 'email-bestaetigen', 'forum', 'umfragen'];

    /**
     * Prefixes whose routes resolve upper/lower case themselves (profiles redirect to the
     * stored nickname); step 3 would only send a 404 on to another 404 there.
     */
    public const CASE_AWARE_PREFIXES = ['mitglieder'];

    public function __construct(
        private readonly ContentResolver $content,
        private readonly Router $router,
    ) {}

    public function respond(Request $request): ?RedirectResponse
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return null;
        }

        [$rawPath, $rawQuery] = array_pad(explode('?', $request->getRequestUri(), 2), 2, '');
        $normalized = Redirect::normalizePath(self::decoded($rawPath.($rawQuery === '' ? '' : '?'.$rawQuery)));
        [$path] = explode('?', $normalized, 2);

        $response = $this->stored($this->candidates($normalized))
            ?? $this->lowercased($rawPath, $rawQuery)
            ?? $this->legacyProfile($path, $rawQuery)
            ?? $this->legacyForum($path, $rawQuery);

        if ($response !== null) {
            return $response;
        }

        $first = explode('/', ltrim($path, '/'))[0];

        if (in_array($first, self::SITE_PREFIXES, true)) {
            return null;
        }

        $model = $this->content->resolve($path);
        if ($model !== null && ! $this->content->isPublic($model)) {
            return $this->temporary($this->content->fallbackFor($model));
        }

        $folder = $this->legacyFolder($first);
        if ($folder === null && ! self::hasLegacyExtension($path)) {
            return null;
        }

        return $this->stored($this->ancestors($path), status: 302)
            ?? $this->temporary($folder ?? ContentUrl::overview('home'));
    }

    private static function hasLegacyExtension(string $path): bool
    {
        $extension = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, self::LEGACY_EXTENSIONS, true);
    }

    /**
     * Percent-decoded and valid UTF-8 (old links use Latin-1, e.g. %FC for ü); a
     * literal "%" is re-escaped because normalizePath() decodes once more.
     */
    private static function decoded(string $uri): string
    {
        $decoded = rawurldecode($uri);

        if (! mb_check_encoding($decoded, 'UTF-8')) {
            $decoded = mb_convert_encoding($decoded, 'UTF-8', 'ISO-8859-1');
        }

        return str_replace('%', '%25', $decoded);
    }

    /**
     * Lookup keys in order of preference: the full normalized path, then the path
     * with only the known parameters, then the directory of an index file.
     *
     * @return list<string>
     */
    private function candidates(string $normalized): array
    {
        [$path, $query] = array_pad(explode('?', $normalized, 2), 2, '');

        $known = array_values(array_filter(
            $query === '' ? [] : explode('&', $query),
            fn (string $pair) => in_array(explode('=', $pair, 2)[0], self::KNOWN_PARAMS, true),
        ));
        $withKnown = fn (string $p) => $known === [] ? $p : $p.'?'.implode('&', $known);

        $candidates = [$normalized, $withKnown($path)];

        $extensions = implode('|', array_map(fn (string $e) => preg_quote($e, '#'), self::LEGACY_EXTENSIONS));
        if (preg_match("#^(.*)/index\\.(?:{$extensions})$#", $path, $m)) {
            $directory = $m[1] === '' ? '/' : $m[1];
            $candidates[] = $withKnown($directory);
            $candidates[] = $directory;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Parent paths of $path, nearest first, without "/" itself.
     *
     * @return list<string>
     */
    private function ancestors(string $path): array
    {
        $segments = array_values(array_filter(explode('/', $path), fn (string $s) => $s !== ''));
        $ancestors = [];

        for ($i = count($segments) - 1; $i >= 1; $i--) {
            $ancestors[] = '/'.implode('/', array_slice($segments, 0, $i));
        }

        return $ancestors;
    }

    /**
     * Redirect for the first candidate with a stored, safe target.
     *
     * @param  list<string>  $candidates
     * @param  int|null  $status  forced status (ancestor matches are temporary)
     */
    private function stored(array $candidates, ?int $status = null): ?RedirectResponse
    {
        if ($candidates === []) {
            return null;
        }

        $redirects = Redirect::query()->whereIn('from_path', $candidates)->get()->keyBy('from_path');

        foreach ($candidates as $candidate) {
            $redirect = $redirects->get($candidate);

            if ($redirect === null) {
                continue;
            }

            if (! Redirect::isSafeTarget($redirect->to_url)) {
                Log::warning('Weiterleitung mit unsicherem Ziel ignoriert.', ['id' => $redirect->id, 'from_path' => $redirect->from_path]);

                continue;
            }

            $this->countHit($redirect);

            return $this->toTarget($redirect->to_url, $status ?? $redirect->status_code);
        }

        return null;
    }

    /**
     * A relative target pointing to content that is not public leads to the nearest
     * public overview instead (302), so old links never end on a 404.
     */
    private function toTarget(string $target, int $status): RedirectResponse
    {
        if (str_starts_with($target, '/')) {
            $model = $this->content->resolve($target);

            if ($model !== null && ! $this->content->isPublic($model)) {
                return $this->temporary($this->content->fallbackFor($model));
            }
        }

        return $this->redirectTo($target, $status);
    }

    private function lowercased(string $rawPath, string $rawQuery): ?RedirectResponse
    {
        $path = self::decoded($rawPath);
        $path = str_replace('%25', '%', $path);
        $lower = mb_strtolower($path);

        if ($lower === $path || in_array(explode('/', ltrim($lower, '/'))[0], self::CASE_AWARE_PREFIXES, true)) {
            return null;
        }

        $target = self::siteRelative(implode('/', array_map(rawurlencode(...), explode('/', $lower))));

        try {
            $this->router->getRoutes()->match(Request::create($target, 'GET'));
        } catch (HttpExceptionInterface) {
            return null;
        }

        return $this->redirectTo($target.($rawQuery === '' ? '' : '?'.$rawQuery), 301);
    }

    /**
     * Old profile addresses of the community: profil.(php|stvc)?usernickname=… and the
     * framesets with feature=benutzerprofil. Known members => 301 to the profile, unknown
     * (or anonymized) => 302 to the member list. Other community pages fall through.
     */
    private function legacyProfile(string $path, string $rawQuery): ?RedirectResponse
    {
        if (preg_match('#^/community/(frameset|frameset_innen|profil)\.(?:php|stvc)$#', $path, $m) !== 1) {
            return null;
        }

        $params = self::legacyQuery($rawQuery);

        if ($m[1] !== 'profil' && mb_strtolower($params['feature'] ?? '') !== 'benutzerprofil') {
            return null;
        }

        $user = User::findByNickname($params['usernickname'] ?? '');

        return $user === null
            ? $this->temporary(route('members.index', [], false))
            : $this->redirectTo((string) $user->profileUrl(), 301);
    }

    /**
     * Old forum addresses (LegacyForumUrl): real targets 301, the forum index as
     * fallback 302. Other community pages fall through.
     */
    private function legacyForum(string $path, string $rawQuery): ?RedirectResponse
    {
        $target = LegacyForumUrl::resolve($path, self::legacyQuery($rawQuery));

        if ($target === null) {
            return null;
        }

        return $target === LegacyForumUrl::FALLBACK ? $this->temporary($target) : $this->redirectTo($target, 301);
    }

    /**
     * Query parameters of an old link: lower-case keys, first value wins.
     *
     * @return array<string, string>
     */
    private static function legacyQuery(string $rawQuery): array
    {
        $params = [];

        foreach (explode('&', $rawQuery) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            // Old templates wrote "&amp;" into links; some crawlers kept it.
            $key = mb_strtolower((string) preg_replace('/^(?:amp;)+/i', '', urldecode($key)));
            $params[$key] ??= self::queryValue($value);
        }

        return $params;
    }

    /**
     * A query value decoded like PHP's $_GET ("+" is a space); old links use Latin-1.
     */
    private static function queryValue(string $raw): string
    {
        $value = urldecode($raw);

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }

    private function legacyFolder(string $first): ?string
    {
        /** @var array<string, string> $folders */
        $folders = config('stvc.redirects.legacy_folders', []);

        return $folders[$first] ?? null;
    }

    private function temporary(string $target): RedirectResponse
    {
        return $this->redirectTo($target, 302);
    }

    /**
     * The only place that builds a response: anything but an http(s) URL becomes a
     * path on this site, so no step can emit "//host" or "/\host" (open redirect).
     */
    private function redirectTo(string $target, int $status): RedirectResponse
    {
        if (preg_match('#^https?://#i', $target) !== 1) {
            $target = self::siteRelative($target);
        }

        return new RedirectResponse(url($target), $status);
    }

    private static function siteRelative(string $path): string
    {
        return '/'.ltrim($path, '/\\');
    }

    /**
     * Query update without model events and without touching updated_at.
     */
    private function countHit(Redirect $redirect): void
    {
        if (! config('stvc.redirects.count_hits')) {
            return;
        }

        Redirect::query()->whereKey($redirect->getKey())->toBase()->increment('hits', 1, ['last_hit_at' => now()]);
    }
}
