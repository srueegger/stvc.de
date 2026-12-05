<?php

namespace App\Models;

use Database\Factories\RedirectFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    /** @use HasFactory<RedirectFactory> */
    use HasFactory;

    /**
     * Allowed targets: http(s) URLs or site-absolute paths, never protocol-relative
     * ("//host") or backslash variants ("/\host") that browsers treat as another host.
     */
    public const TARGET_PATTERN = '#^(https?://\S+|/(?![/\\\\])\S*)$#iD';

    protected $fillable = ['from_path', 'to_url', 'status_code', 'hits', 'last_hit_at'];

    protected $attributes = [
        'status_code' => 301,
        'hits' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    /** @return Attribute<string, string> */
    protected function fromPath(): Attribute
    {
        return Attribute::set(fn (string $value) => static::normalizePath($value));
    }

    /**
     * Lowercase, no scheme/host, query parameters sorted alphabetically by key.
     */
    public static function normalizePath(string $pathWithQuery): string
    {
        $value = mb_strtolower(rawurldecode(trim($pathWithQuery)));
        $value = preg_replace('#^(?:[a-z][a-z0-9+.-]*:)?//[^/?\#]*#', '', $value);
        $value = explode('#', $value, 2)[0];

        [$path, $query] = array_pad(explode('?', $value, 2), 2, '');
        $path = $path === '' ? '/' : ($path === '/' ? '/' : rtrim($path, '/'));
        $path = $path === '' ? '/' : $path;

        $pairs = array_values(array_filter(explode('&', $query), fn (string $p) => $p !== ''));
        usort($pairs, fn (string $a, string $b) => strcmp(explode('=', $a, 2)[0], explode('=', $b, 2)[0]) ?: strcmp($a, $b));

        return $pairs === [] ? $path : $path.'?'.implode('&', $pairs);
    }

    public static function isSafeTarget(string $url): bool
    {
        return preg_match(self::TARGET_PATTERN, $url) === 1;
    }
}
