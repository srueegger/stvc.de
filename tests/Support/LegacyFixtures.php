<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hilfsfunktionen, um Alttabellen der alten STVC-Datenbank in Tests nachzubilden.
 *
 * In Tests zeigen die Verbindungen "legacy", "legacy_community" (Praefix legacy_stvc_) und
 * "legacy_forum" (Praefix legacy_stvcforum_) und "legacy_polls" (Praefix legacy_stvcumfragen_) auf die Test-Datenbank. Die Alttabellen
 * werden einmal pro Testprozess angelegt (eigene Verbindung, damit das DDL die
 * Transaktion von RefreshDatabase nicht beruehrt) und vor jedem Test geleert.
 */
trait LegacyFixtures
{
    private static bool $legacySchemaLoaded = false;

    /** @var list<string> */
    private static array $legacyTables = [];

    /** Praefix der Community-Alttabellen in schema.sql (phpunit.xml: LEGACY_COMMUNITY_DB_PREFIX). */
    private const LEGACY_COMMUNITY_PREFIX = 'legacy_stvc_';

    /** Praefix der Forum-Alttabellen in schema.sql (phpunit.xml: LEGACY_FORUM_DB_PREFIX). */
    private const LEGACY_FORUM_PREFIX = 'legacy_stvcforum_';

    /** Praefix der Umfragen-Alttabellen in schema.sql (phpunit.xml: LEGACY_POLLS_DB_PREFIX). */
    private const LEGACY_POLLS_PREFIX = 'legacy_stvcumfragen_';

    public function loadLegacySchema(): void
    {
        $testDatabase = config('database.connections.'.config('database.default').'.database');

        foreach (['legacy', 'legacy_community', 'legacy_forum', 'legacy_polls'] as $name) {
            $legacyDatabase = config("database.connections.{$name}.database");

            if ($legacyDatabase !== $testDatabase) {
                throw new RuntimeException(
                    "Die Verbindung '{$name}' zeigt auf '{$legacyDatabase}', erwartet wird die Test-Datenbank '{$testDatabase}'. Abbruch, damit keine echten Altdaten geleert werden."
                );
            }
        }

        // Ohne Praefix waere legacyCommunityRow('users') die eigene Tabelle users.
        $prefix = config('database.connections.legacy_community.prefix');

        if ($prefix !== self::LEGACY_COMMUNITY_PREFIX) {
            throw new RuntimeException(
                "Die Verbindung 'legacy_community' hat das Praefix '{$prefix}', erwartet wird '".self::LEGACY_COMMUNITY_PREFIX."' (wie in tests/Fixtures/Legacy/schema.sql). Abbruch, damit keine eigenen Tabellen beschrieben werden."
            );
        }

        $forumPrefix = config('database.connections.legacy_forum.prefix');

        if ($forumPrefix !== self::LEGACY_FORUM_PREFIX) {
            throw new RuntimeException(
                "Die Verbindung 'legacy_forum' hat das Praefix '{$forumPrefix}', erwartet wird '".self::LEGACY_FORUM_PREFIX."' (wie in tests/Fixtures/Legacy/schema.sql). Abbruch, damit keine eigenen Tabellen beschrieben werden."
            );
        }

        $pollsPrefix = config('database.connections.legacy_polls.prefix');

        if ($pollsPrefix !== self::LEGACY_POLLS_PREFIX) {
            throw new RuntimeException(
                "Die Verbindung 'legacy_polls' hat das Praefix '{$pollsPrefix}', erwartet wird '".self::LEGACY_POLLS_PREFIX."' (wie in tests/Fixtures/Legacy/schema.sql). Abbruch, damit keine eigenen Tabellen beschrieben werden."
            );
        }

        $connection = DB::connection('legacy');

        if (! self::$legacySchemaLoaded) {
            $sql = '';

            foreach (['schema.sql', 'stvcumfragen.sql'] as $file) {
                $part = file_get_contents(base_path('tests/Fixtures/Legacy/'.$file));

                if ($part === false) {
                    throw new RuntimeException("tests/Fixtures/Legacy/{$file} nicht lesbar.");
                }

                $sql .= $part."\n";
            }

            foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
                if (preg_match('/CREATE TABLE IF NOT EXISTS `(\w+)`/', $statement, $m)) {
                    self::$legacyTables[] = $m[1];
                    $connection->statement($statement);
                }
            }

            self::$legacySchemaLoaded = true;
        }

        foreach (self::$legacyTables as $table) {
            $connection->statement("TRUNCATE TABLE `{$table}`");
        }
    }

    /**
     * Fuegt eine Zeile in eine Alttabelle ein und kodiert alle Strings wie das alte CMS
     * (UTF-8 nach Windows-1252, dann rawurlencode). Strings mit Praefix "raw:" werden
     * unveraendert (ohne Praefix) gespeichert, z. B. fuer bereits kodierte Werte.
     *
     * @param  array<string, mixed>  $values
     */
    public function legacyRow(string $table, array $values): int
    {
        $encoded = $this->legacyEncode($values);

        return (int) DB::connection('legacy')->table($table)->insertGetId($encoded);
    }

    /**
     * Wie legacyRow(), aber fuer eine Tabelle der alten Community-Datenbank
     * (Verbindung legacy_community, Tabellenname ohne Praefix, z. B. "users").
     *
     * @param  array<string, mixed>  $values
     */
    public function legacyCommunityRow(string $table, array $values): int
    {
        if (config('database.connections.legacy_community.prefix') !== self::LEGACY_COMMUNITY_PREFIX) {
            throw new RuntimeException("Die Verbindung 'legacy_community' hat nicht das Test-Praefix, Abbruch.");
        }

        return (int) DB::connection('legacy_community')->table($table)->insertGetId($this->legacyEncode($values));
    }

    /**
     * Wie legacyRow(), aber fuer eine Tabelle der alten Forum-Datenbank
     * (Verbindung legacy_forum, Tabellenname ohne Praefix, z. B. "beitraege").
     *
     * @param  array<string, mixed>  $values
     */
    public function legacyForumRow(string $table, array $values): int
    {
        if (config('database.connections.legacy_forum.prefix') !== self::LEGACY_FORUM_PREFIX) {
            throw new RuntimeException("Die Verbindung 'legacy_forum' hat nicht das Test-Praefix, Abbruch.");
        }

        return (int) DB::connection('legacy_forum')->table($table)->insertGetId($this->legacyEncode($values));
    }

    /**
     * Wie legacyRow(), aber fuer eine Tabelle der alten Umfragen-Datenbank
     * (Verbindung legacy_polls, Tabellenname ohne Praefix, z. B. "umfragen").
     *
     * @param  array<string, mixed>  $values
     */
    public function legacyPollRow(string $table, array $values): int
    {
        if (config('database.connections.legacy_polls.prefix') !== self::LEGACY_POLLS_PREFIX) {
            throw new RuntimeException("Die Verbindung 'legacy_polls' hat nicht das Test-Praefix, Abbruch.");
        }

        return (int) DB::connection('legacy_polls')->table($table)->insertGetId($this->legacyEncode($values));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function legacyEncode(array $values): array
    {
        return array_map(function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            if (str_starts_with($value, 'raw:')) {
                return substr($value, 4);
            }

            return rawurlencode(mb_convert_encoding($value, 'Windows-1252', 'UTF-8'));
        }, $values);
    }
}
