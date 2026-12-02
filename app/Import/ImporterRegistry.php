<?php

namespace App\Import;

use App\Import\Importers\Importer;

/**
 * Fixed import order; only keys whose importer class exists are mapped.
 * Later tasks add their class via $map; tests can register their own.
 */
class ImporterRegistry
{
    /** @var list<string> */
    public const ORDER = [
        'authors', 'series', 'episodes', 'viewerships', 'characters', 'articles',
        'reviews', 'archive', 'files', 'media', 'comments', 'redirects',
    ];

    /** @var array<string, class-string<Importer>> */
    private const MAP = [
    ];

    /** @var array<string, class-string<Importer>> */
    private array $registered = [];

    /**
     * @param  class-string<Importer>  $class
     */
    public function register(string $key, string $class): void
    {
        if (! in_array($key, self::ORDER, true)) {
            throw new \InvalidArgumentException("Unbekannter Importer-Key '{$key}'.");
        }

        $this->registered[$key] = $class;
    }

    /**
     * Known keys in fixed order.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return self::ORDER;
    }

    /**
     * Importer classes by key for all implemented keys, in fixed order.
     *
     * @return array<string, class-string<Importer>>
     */
    public function map(): array
    {
        $all = [...self::MAP, ...$this->registered];
        $ordered = [];

        foreach (self::ORDER as $key) {
            if (isset($all[$key]) && class_exists($all[$key])) {
                $ordered[$key] = $all[$key];
            }
        }

        return $ordered;
    }

    /**
     * @return list<class-string<Importer>>
     */
    public function ordered(): array
    {
        return array_values($this->map());
    }
}
