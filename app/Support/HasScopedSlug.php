<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Generates a stable, URL-safe slug on creation.
 *
 * The slug is unique within the columns returned by slugScope(); collisions
 * get a numeric suffix (-2, -3, ...). It is never regenerated on later changes.
 */
trait HasScopedSlug
{
    private const SLUG_MAX_LENGTH = 200;

    /**
     * Column names within which the slug must be unique (empty = globally unique).
     *
     * @return array<int, string>
     */
    abstract public function slugScope(): array;

    abstract public function slugSource(): string;

    public static function bootHasScopedSlug(): void
    {
        static::creating(function (self $model): void {
            $model->prepareSlugScope();

            if (blank($model->getAttribute('slug'))) {
                $model->setAttribute('slug', $model->generateUniqueSlug());
            }
        });
    }

    /**
     * Hook to populate scope columns before the slug is generated (runs on creating).
     */
    protected function prepareSlugScope(): void {}

    public function generateUniqueSlug(): string
    {
        $base = Str::slug($this->slugSource(), '-', 'de');
        if ($base === '') {
            $base = Str::slug(class_basename($this), '-', 'de');
        }

        // Keep room for the numeric suffix within the 255-char column; never end on a hyphen.
        $base = rtrim(substr($base, 0, self::SLUG_MAX_LENGTH), '-');

        $slug = $base;
        $suffix = 2;
        while ($this->slugExists($slug)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    protected function slugExists(string $slug): bool
    {
        $query = static::query()->withoutGlobalScopes()->where('slug', $slug);

        foreach ($this->slugScope() as $column) {
            $query->where($column, $this->getAttribute($column));
        }

        return $query->exists();
    }
}
