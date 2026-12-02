<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hilfsfunktionen, um Alttabellen der alten STVC-Datenbank in Tests nachzubilden.
 *
 * In Tests zeigt die Verbindung "legacy" auf die Test-Datenbank. Die Alttabellen
 * werden einmal pro Testprozess angelegt (eigene Verbindung, damit das DDL die
 * Transaktion von RefreshDatabase nicht beruehrt) und vor jedem Test geleert.
 */
trait LegacyFixtures
{
    private static bool $legacySchemaLoaded = false;

    /** @var list<string> */
    private static array $legacyTables = [];

    public function loadLegacySchema(): void
    {
        $legacyDatabase = config('database.connections.legacy.database');
        $testDatabase = config('database.connections.'.config('database.default').'.database');

        if ($legacyDatabase !== $testDatabase) {
            throw new RuntimeException(
                "Die Verbindung 'legacy' zeigt auf '{$legacyDatabase}', erwartet wird die Test-Datenbank '{$testDatabase}'. Abbruch, damit keine echten Altdaten geleert werden."
            );
        }

        $connection = DB::connection('legacy');

        if (! self::$legacySchemaLoaded) {
            $sql = file_get_contents(base_path('tests/Fixtures/Legacy/schema.sql'));

            if ($sql === false) {
                throw new RuntimeException('tests/Fixtures/Legacy/schema.sql nicht lesbar.');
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
        $encoded = array_map(function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            if (str_starts_with($value, 'raw:')) {
                return substr($value, 4);
            }

            return rawurlencode(mb_convert_encoding($value, 'Windows-1252', 'UTF-8'));
        }, $values);

        return (int) DB::connection('legacy')->table($table)->insertGetId($encoded);
    }
}
