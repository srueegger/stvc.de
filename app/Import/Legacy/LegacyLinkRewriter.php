<?php

namespace App\Import\Legacy;

use App\Models\Redirect;

/**
 * Rewrites links of imported rich text that point to old internal URLs
 * (absolute on one of config('stvc-import.legacy_hosts'), root-relative or
 * relative) to their redirect target. Relative links are resolved against
 * config('stvc-import.relative_link_bases') in order; the first base with a
 * redirect wins. Unknown links, external links, mailto: etc. stay unchanged.
 * Rewritten links point to new URLs that are no redirect sources, so a second
 * pass changes nothing.
 */
class LegacyLinkRewriter
{
    private const HREF = '/(\bhref\s*=\s*)(["\'])(.*?)\2/is';

    private int $rewritten = 0;

    /** @var list<string> */
    private array $hosts;

    /** @var list<string> */
    private array $bases;

    /**
     * @param  array<string, string>  $redirects  normalized from_path => to_url
     */
    public function __construct(private readonly array $redirects)
    {
        $this->hosts = array_map('strtolower', config('stvc-import.legacy_hosts', []));
        $this->bases = config('stvc-import.relative_link_bases', ['/']);
    }

    public static function fromDatabase(): self
    {
        return new self(Redirect::query()->pluck('to_url', 'from_path')->all());
    }

    public function rewrite(string $html): string
    {
        return (string) preg_replace_callback(self::HREF, function (array $m): string {
            $href = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $target = $this->target($href);

            if ($target === null || $target === $href) {
                return $m[0];
            }

            $this->rewritten++;

            return $m[1].$m[2].htmlspecialchars($target, ENT_QUOTES, 'UTF-8').$m[2];
        }, $html);
    }

    /**
     * Number of links rewritten by this instance so far.
     */
    public function rewrittenCount(): int
    {
        return $this->rewritten;
    }

    private function target(string $href): ?string
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }

        if (preg_match('#^(?:https?:)?//([^/?\#:]+)(?::\d+)?(.*)$#i', $href, $m)) {
            if (! in_array(strtolower($m[1]), $this->hosts, true)) {
                return null;
            }

            return $this->lookup($m[2] === '' ? '/' : $m[2], allowRoot: true);
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return null;
        }

        if (str_starts_with($href, '/')) {
            return $this->lookup($href, allowRoot: true);
        }

        foreach ($this->bases as $base) {
            if (($target = $this->lookup($this->resolve($base, $href))) !== null) {
                return $target;
            }
        }

        return null;
    }

    private function lookup(string $path, bool $allowRoot = false): ?string
    {
        // Session ids of the old site are no part of the address.
        $path = (string) preg_replace('/(?<=[?&])sitzungsid=[^&#]*(?:&|(?=#)|$)/i', '', $path);
        $normalized = Redirect::normalizePath(rtrim($path, '?&'));

        if ($normalized === '/') {
            return $allowRoot ? '/' : null;
        }

        return $this->redirects[$normalized] ?? null;
    }

    /**
     * Joins a relative reference onto a base folder and removes dot segments
     * ("../" above the root is dropped, as browsers do).
     */
    private function resolve(string $base, string $relative): string
    {
        $suffix = '';

        if (preg_match('/^([^?#]*)([?#].*)$/s', $relative, $m)) {
            [$relative, $suffix] = [$m[1], $m[2]];
        }

        $segments = [];

        foreach (explode('/', rtrim($base, '/').'/'.$relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return '/'.implode('/', $segments).$suffix;
    }
}
