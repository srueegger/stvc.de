<?php

namespace App\Console\Commands;

use App\Models\Redirect;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

#[Signature('stvc:check-redirects {--limit= : Höchstens so viele Weiterleitungen prüfen} {--report=storage/app/redirect-check.json : Pfad des JSON-Berichts}')]
#[Description('Prüft alle gespeicherten Weiterleitungen über den HTTP-Kernel und meldet, wo sie enden')]
class CheckRedirects extends Command
{
    /** Internal redirects followed per stored path before giving up. */
    public const MAX_HOPS = 5;

    /** Categories of the final status, in output order. */
    public const CATEGORIES = ['200', '3xx extern', '404', '5xx', 'andere'];

    /**
     * Exit code FAILURE if a path ends on 404 or a server error.
     */
    public function handle(Kernel $kernel): int
    {
        // Prüfaufrufe zählen nicht als Treffer und legen keine Sitzungen an.
        config(['stvc.redirects.count_hits' => false, 'session.driver' => 'null']);

        $base = rtrim((string) config('app.url'), '/');
        $limit = $this->option('limit') === null ? null : max(0, (int) $this->option('limit'));

        $counts = array_fill_keys(self::CATEGORIES, 0);
        $problems = [];
        $total = 0;

        $query = Redirect::query()->orderBy('id');
        $bar = $this->output->createProgressBar($limit ?? $query->count());

        foreach ($query->lazyById(500) as $redirect) {
            if ($limit !== null && $total >= $limit) {
                break;
            }

            [$status, $chain] = $this->follow($kernel, $base, $redirect->from_path);
            $category = $this->category($status, $chain);

            $counts[$category]++;
            $total++;

            if ($status !== 200) {
                $problems[] = ['from_path' => $redirect->from_path, 'status' => $status, 'chain' => $chain];
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->writeReport($total, $counts, $problems);

        $this->table(['Endstatus', 'Anzahl'], array_map(fn (string $c) => [$c, $counts[$c]], self::CATEGORIES));
        $this->line("{$total} Weiterleitungen geprüft, Bericht: {$this->reportPath()}");

        return $counts['404'] > 0 || $counts['5xx'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * GET through the HTTP kernel, following internal redirects.
     *
     * @return array{0: int, 1: list<array{url: string, status: int}>}
     */
    private function follow(Kernel $kernel, string $base, string $fromPath): array
    {
        $chain = [];
        $url = $fromPath;

        for ($hop = 0; $hop <= self::MAX_HOPS; $hop++) {
            $request = Request::create($base.self::encoded($url), 'GET');
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            $status = $response->getStatusCode();
            $chain[] = ['url' => $url, 'status' => $status];

            if (! $response->isRedirection()) {
                return [$status, $chain];
            }

            $location = (string) $response->headers->get('Location');
            $next = $this->internalPath($base, $location);

            if ($next === null) {
                // Fremder Host: nicht aufgerufen, Status 0.
                $chain[] = ['url' => $location, 'status' => 0];

                return [$status, $chain];
            }

            $url = $next;
        }

        return [$status, $chain];
    }

    /**
     * Path (+ query) of a location on this site, null for another host.
     */
    private function internalPath(string $base, string $location): ?string
    {
        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            return $location;
        }

        if ($location === $base || str_starts_with($location, $base.'/') || str_starts_with($location, $base.'?')) {
            $rest = substr($location, strlen($base));

            return $rest === '' || $rest[0] === '?' ? '/'.$rest : $rest;
        }

        return null;
    }

    /**
     * Stored paths are decoded (spaces, umlauts); the request needs them percent-encoded.
     * Existing escapes in a location are kept.
     */
    private static function encoded(string $url): string
    {
        [$path, $query] = array_pad(explode('?', $url, 2), 2, null);
        $encode = fn (string $part) => rawurlencode(rawurldecode($part));

        $path = implode('/', array_map($encode, explode('/', $path)));

        if ($query === null || $query === '') {
            return $path;
        }

        $pairs = array_map(
            fn (string $pair) => implode('=', array_map($encode, explode('=', $pair, 2))),
            explode('&', $query),
        );

        return $path.'?'.implode('&', $pairs);
    }

    /**
     * @param  list<array{url: string, status: int}>  $chain
     */
    private function category(int $status, array $chain): string
    {
        $last = $chain[array_key_last($chain)];

        return match (true) {
            $status === Response::HTTP_OK => '200',
            $status >= 300 && $status < 400 && $last['status'] === 0 => '3xx extern',
            $status === Response::HTTP_NOT_FOUND => '404',
            $status >= 500 => '5xx',
            default => 'andere',
        };
    }

    /**
     * @param  array<string, int>  $counts
     * @param  list<array{from_path: string, status: int, chain: list<array{url: string, status: int}>}>  $problems
     */
    private function writeReport(int $total, array $counts, array $problems): void
    {
        $path = $this->reportPath();
        File::ensureDirectoryExists(dirname($path));

        File::put($path, (string) json_encode([
            'checked_at' => now()->toIso8601String(),
            'total' => $total,
            'counts' => $counts,
            'problems' => $problems,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function reportPath(): string
    {
        $path = (string) $this->option('report');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
