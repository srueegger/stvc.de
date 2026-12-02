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
