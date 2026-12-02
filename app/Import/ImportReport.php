<?php

namespace App\Import;

use Throwable;

/**
 * Collects counters, warnings and errors of an import run.
 */
class ImportReport
{
    /** @var array<string, array{created:int, updated:int, skipped:int, warnings:int, errors:int}> */
    private array $counts = [];

    /** @var list<array{type:string, reason:string, count:int}> */
    private array $skipReasons = [];

    /** @var list<array{type:string, legacy_ref:string, message:string}> */
    private array $warnings = [];

    /** @var list<array{type:string, legacy_ref:string, message:string}> */
    private array $errors = [];

    /** @var array<string, array<string, int>> type => name => value */
    private array $metrics = [];

    public function created(string $type): void
    {
        $this->bump($type, 'created');
    }

    public function updated(string $type): void
    {
        $this->bump($type, 'updated');
    }

    public function skipped(string $type, string $reason): void
    {
        $this->bump($type, 'skipped');

        foreach ($this->skipReasons as &$entry) {
            if ($entry['type'] === $type && $entry['reason'] === $reason) {
                $entry['count']++;

                return;
            }
        }
        unset($entry);

        $this->skipReasons[] = ['type' => $type, 'reason' => $reason, 'count' => 1];
    }

    public function warn(string $type, string $legacyRef, string $message): void
    {
        $this->bump($type, 'warnings');
        $this->warnings[] = ['type' => $type, 'legacy_ref' => $legacyRef, 'message' => $message];
    }

    public function error(string $type, string $legacyRef, Throwable $e): void
    {
        $this->bump($type, 'errors');
        $this->errors[] = [
            'type' => $type,
            'legacy_ref' => $legacyRef,
            'message' => $e::class.': '.$e->getMessage().' ('.$e->getFile().':'.$e->getLine().')',
        ];
    }

    /**
     * Adds to a named figure that is no record count (e.g. rewritten links).
     */
    public function metric(string $type, string $name, int $value): void
    {
        $this->metrics[$type][$name] = ($this->metrics[$type][$name] ?? 0) + $value;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function metrics(): array
    {
        return $this->metrics;
    }

    /**
     * Warnings grouped by type and message pattern (numbers replaced by "#", details
     * after the first colon cut off), most frequent first.
     *
     * @return list<array{type:string, message:string, count:int}>
     */
    public function warningSummary(?int $limit = null): array
    {
        $groups = [];

        foreach ($this->warnings as $warning) {
            $message = self::pattern($warning['message']);
            $key = $warning['type']."\0".$message;
            $groups[$key] ??= ['type' => $warning['type'], 'message' => $message, 'count' => 0];
            $groups[$key]['count']++;
        }

        $groups = array_values($groups);
        usort($groups, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return $limit === null ? $groups : array_slice($groups, 0, $limit);
    }

    private static function pattern(string $message): string
    {
        $position = strpos($message, ':');

        if ($position !== false) {
            $message = substr($message, 0, $position).': …';
        }

        return (string) preg_replace('/\d+(?:[.,]\d+)*/', '#', $message);
    }

    /**
     * @return array<string, array{created:int, updated:int, skipped:int, warnings:int, errors:int}>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    public function writeTo(string $path): void
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents($path, json_encode([
            'counts' => $this->counts,
            'skip_reasons' => $this->skipReasons,
            'metrics' => $this->metrics,
            'warning_summary' => $this->warningSummary(),
            'warnings' => $this->warnings,
            'errors' => $this->errors,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function bump(string $type, string $counter): void
    {
        $this->counts[$type] ??= ['created' => 0, 'updated' => 0, 'skipped' => 0, 'warnings' => 0, 'errors' => 0];
        $this->counts[$type][$counter]++;
    }
}
