<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache for data that is the same for every visitor (navigation, home blocks, series
 * overview, sitemap, magazine filter options). Never for session/user-dependent output,
 * previews or drafts.
 *
 * Every key carries the current content version (site:v{version}:{key}); flush() raises the
 * version, so all fragments become invalid at once without tags or Cache::flush() (which
 * would also hit other data in the same store). Old fragments expire through the TTL.
 */
class SiteCache
{
    public const VERSION_KEY = 'site:version';

    /** Nesting depth of deferred() blocks; bumps inside are replaced by one at the end. */
    private static int $deferDepth = 0;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::remember(
            'site:v'.self::version().':'.$key,
            max(1, (int) config('stvc.cache.ttl', 600)),
            $callback,
        );
    }

    /**
     * Invalidates all fragments by raising the content version. Inside deferred() the
     * bump is postponed to the end of the outermost block.
     */
    public static function flush(): void
    {
        if (self::$deferDepth > 0) {
            return;
        }

        self::ensureVersion();
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * Runs $callback without single bumps and raises the version exactly once at the end
     * (also when the callback fails), e.g. for imports and the scheduler.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function deferred(Closure $callback): mixed
    {
        self::$deferDepth++;

        try {
            return $callback();
        } finally {
            self::$deferDepth--;
            if (self::$deferDepth === 0) {
                self::flush();
            }
        }
    }

    public static function version(): int
    {
        return self::ensureVersion();
    }

    /**
     * The version key is stored without TTL. Should the store still lose it (eviction,
     * restart without persistence), it restarts at the current time in milliseconds: always
     * above every earlier counter value, so no old fragment can come back.
     */
    private static function ensureVersion(): int
    {
        $version = Cache::get(self::VERSION_KEY);

        if (! is_numeric($version)) {
            Cache::add(self::VERSION_KEY, (int) floor(microtime(true) * 1000));
            $version = Cache::get(self::VERSION_KEY);
        }

        return (int) $version;
    }
}
