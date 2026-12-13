<?php

namespace App\Import\Legacy;

use App\Import\Importers\MemberImporter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Nicknames of the old community (stvc.users.nickname) and their imported accounts.
 *
 * Later importers (forum, guestbook, friends, ...) store authors as nickname, not as id;
 * resolve() maps such a nickname to the imported account via the legacy id, so a
 * renamed account is still found. The alias list (JSON file config('stvc.legacy.nickname_aliases'),
 * legacy nickname => nickname in the new system) is applied first. Lookups are cached
 * per run (flush() resets).
 */
class LegacyNickname
{
    /** @var array<string, int>|null normalized nickname => legacy users.id */
    private static ?array $legacyIds = null;

    /** @var array<string, User|null> normalized nickname => account */
    private static array $resolved = [];

    /** @var array<string, string>|null normalized legacy nickname => nickname in the new system */
    private static ?array $aliases = null;

    /**
     * Decoded nickname as shown (trimmed, case kept), or null when empty.
     */
    public static function decode(?string $raw): ?string
    {
        $nickname = trim((string) LegacyText::decode($raw));

        return $nickname === '' ? null : $nickname;
    }

    /**
     * Comparison key: decoded, trimmed, lower case.
     */
    public static function normalize(string $nick): string
    {
        return mb_strtolower(self::decode($nick) ?? '');
    }

    /**
     * The imported account of a legacy nickname, or null (unknown, deleted or skipped member).
     */
    public static function resolve(string $nick): ?User
    {
        $key = self::normalize($nick);

        if ($key === '') {
            return null;
        }

        if (array_key_exists($key, self::$resolved)) {
            return self::$resolved[$key];
        }

        $alias = self::aliases()[$key] ?? null;

        if ($alias !== null) {
            // users.name collation: case-insensitive, like the legacy lookup.
            return self::$resolved[$key] = User::query()->where('name', $alias)->first();
        }

        $legacyId = self::legacyIds()[$key] ?? null;

        return self::$resolved[$key] = $legacyId === null ? null : User::findByLegacy(MemberImporter::SOURCE, $legacyId);
    }

    /**
     * Forgets cached lookups (Importer::execute() calls it at the start of every importer run).
     */
    public static function flush(): void
    {
        self::$legacyIds = null;
        self::$resolved = [];
        self::$aliases = null;
    }

    /**
     * The alias list from the JSON file named by config('stvc.legacy.nickname_aliases'),
     * normalized and cached per run; no file configured = no aliases.
     *
     * @return array<string, string>
     *
     * @throws RuntimeException if the configured file is unreadable or not a JSON object of strings
     */
    public static function aliases(): array
    {
        if (self::$aliases !== null) {
            return self::$aliases;
        }

        $aliases = [];

        foreach (self::readAliasFile() as $legacy => $nickname) {
            $key = self::normalize((string) $legacy);
            $nickname = trim($nickname);

            if ($key !== '' && $nickname !== '') {
                $aliases[$key] = $nickname;
            }
        }

        return self::$aliases = $aliases;
    }

    /**
     * @return array<string, string>
     */
    private static function readAliasFile(): array
    {
        $path = config('stvc.legacy.nickname_aliases');

        if (! is_string($path) || trim($path) === '') {
            return [];
        }

        $json = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);
        $aliases = [];

        if (is_array($data) && ($data === [] || ! array_is_list($data))) {
            foreach ($data as $legacy => $nickname) {
                if (! is_string($nickname)) {
                    $aliases = null;

                    break;
                }

                $aliases[(string) $legacy] = $nickname;
            }
        } else {
            $aliases = null;
        }

        if ($aliases === null) {
            throw new RuntimeException("Zuordnungsliste STVC_NICKNAME_ALIASES ({$path}) ist nicht lesbar oder kein JSON-Objekt \"Alt-Nickname\": \"Nickname\".");
        }

        return $aliases;
    }

    /**
     * @return array<string, int>
     */
    private static function legacyIds(): array
    {
        if (self::$legacyIds !== null) {
            return self::$legacyIds;
        }

        $ids = [];

        foreach (DB::connection(MemberImporter::CONNECTION)->table('users')->select(['id', 'nickname'])->lazyById() as $row) {
            $key = self::normalize((string) $row->nickname);

            if ($key !== '') {
                $ids[$key] ??= (int) $row->id;
            }
        }

        return self::$legacyIds = $ids;
    }
}
