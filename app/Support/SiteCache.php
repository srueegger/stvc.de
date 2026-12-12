<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Cache for data that is the same for every visitor (navigation, home blocks, series
 * overview, sitemap, magazine filter options). Never for session/user-dependent output,
 * previews or drafts.
 *
 * Every key carries the current content version (site:v{version}:{key}); flush() raises the
 * version, so all fragments become invalid at once without tags or Cache::flush() (which
 * would also hit other data in the same store). Old fragments expire through the TTL.
 *
 * The store only ever receives scalars and arrays: config/cache.php forbids unserializing
 * classes (serializable_classes = false). Eloquent models and collections are stored as a
 * snapshot (class name, raw database attributes, loaded relations) and rebuilt without a
 * query via newFromBuilder(); casts and enums apply on access as after a database read.
 */
class SiteCache
{
    public const VERSION_KEY = 'site:version';

    /** Nesting depth of deferred() blocks; bumps inside are replaced by one at the end. */
    private static int $deferDepth = 0;

    /** Set when flush() was called inside deferred(); only then the block ends with a bump. */
    private static bool $pending = false;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        $payload = Cache::remember(
            'site:v'.self::version().':'.$key,
            max(1, (int) config('stvc.cache.ttl', 600)),
            fn (): mixed => self::encode($callback()),
        );

        /** @var T */
        return self::decode($payload);
    }

    /**
     * Invalidates all fragments by raising the content version. Inside deferred() the
     * bump is postponed to the end of the outermost block.
     */
    public static function flush(): void
    {
        if (self::$deferDepth > 0) {
            self::$pending = true;

            return;
        }

        self::ensureVersion();
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * Runs $callback without single bumps and raises the version once at the end (also when
     * the callback fails), e.g. for imports and the scheduler. Without any flush() inside the
     * block the version stays unchanged, so a scheduler run without due content keeps the cache.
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
            if (self::$deferDepth === 0 && self::$pending) {
                self::$pending = false;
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

    private const MODEL = "\0model";

    private const COLLECTION = "\0collection";

    /** Turns models and collections into plain arrays; anything else must be scalar/array. */
    private static function encode(mixed $value): mixed
    {
        if ($value instanceof Model) {
            $relations = [];
            foreach ($value->getRelations() as $name => $related) {
                $relations[$name] = self::encode($related);
            }

            return [
                self::MODEL => $value::class,
                'connection' => $value->getConnectionName(),
                'attributes' => array_map(self::scalar(...), $value->getAttributes()),
                'relations' => $relations,
            ];
        }

        if ($value instanceof EloquentCollection) {
            return [self::COLLECTION => $value::class, 'items' => array_map(self::encode(...), $value->all())];
        }

        if (is_array($value)) {
            return array_map(self::encode(...), $value);
        }

        return self::scalar($value);
    }

    private static function scalar(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        throw new LogicException('SiteCache speichert nur Skalare, Arrays, Modelle und Eloquent-Collections, nicht '.get_debug_type($value).'.');
    }

    private static function decode(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (isset($value[self::MODEL]) && is_string($value[self::MODEL]) && is_subclass_of($value[self::MODEL], Model::class)) {
            /** @var Model $model */
            $model = (new $value[self::MODEL])->newFromBuilder($value['attributes'], $value['connection']);
            foreach ($value['relations'] as $name => $related) {
                $model->setRelation($name, self::decode($related));
            }

            return $model;
        }

        if (isset($value[self::COLLECTION]) && is_string($value[self::COLLECTION]) && is_a($value[self::COLLECTION], EloquentCollection::class, true)) {
            return new $value[self::COLLECTION](array_map(self::decode(...), $value['items']));
        }

        return array_map(self::decode(...), $value);
    }
}
