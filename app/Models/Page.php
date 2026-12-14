<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasScopedSlug;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Editable stand-alone page directly below the root (imprint, privacy, contact, ...).
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasScopedSlug;

    /** Slugs taken by routes of the site; the catch-all route and the form exclude them. */
    public const RESERVED_SLUGS = ['serien', 'magazin', 'archiv', 'autoren', 'team', 'suche', 'vorschau', 'admin', 'livewire', 'build', 'storage', 'sitemap', 'up', 'mitglieder', 'konto', 'anmelden', 'abmelden', 'registrieren', 'konto-zurueckholen', 'passwort-zuruecksetzen', 'email-bestaetigen', 'forum', 'umfragen'];

    /**
     * Pages created by the StructureSeeder that the site relies on (footer, home
     * block "community"): their slug is fixed and they cannot be deleted.
     */
    public const SYSTEM_SLUGS = ['impressum', 'datenschutz', 'kontakt', 'community'];

    protected $fillable = ['title', 'slug', 'body', 'is_published', 'show_in_footer', 'sort'];

    protected function casts(): array
    {
        return [
            'body' => SanitizedHtml::class,
            'is_published' => 'boolean',
            'show_in_footer' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function isSystemPage(): bool
    {
        return in_array($this->getOriginal('slug') ?? $this->slug, self::SYSTEM_SLUGS, true);
    }

    public function slugScope(): array
    {
        return [];
    }

    public function slugSource(): string
    {
        return $this->title;
    }

    /**
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Published pages listed in the footer, in display order.
     *
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function scopeFooter(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('show_in_footer', true)
            ->orderBy('sort')
            ->orderBy('id');
    }
}
