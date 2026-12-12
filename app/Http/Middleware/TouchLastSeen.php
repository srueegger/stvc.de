<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records when a signed-in member was last seen, at most once per interval.
 *
 * Written through the query builder: no model events, no updated_at, so neither
 * observers nor the page cache (SiteCache) notice it.
 */
class TouchLastSeen
{
    /** Minutes between two writes per user. */
    public const INTERVAL_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ($user->last_seen_at === null || $user->last_seen_at->lte(now()->subMinutes(self::INTERVAL_MINUTES)))) {
            $now = now();

            User::query()->whereKey($user->getKey())->toBase()->update(['last_seen_at' => $now]);
            $user->setAttribute('last_seen_at', $now)->syncOriginalAttribute('last_seen_at');
        }

        return $next($request);
    }
}
