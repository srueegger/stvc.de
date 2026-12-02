<?php

use App\Models\Page;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use Database\Seeders\StructureSeeder;

it('shows a published page', function () {
    Page::factory()->published()->create(['slug' => 'impressum', 'title' => 'Impressum', 'body' => '<p>Verantwortlich</p>']);

    $this->get('/impressum')->assertOk()->assertSee('<h1', false)->assertSee('Verantwortlich');
});

it('does not show unpublished pages', function () {
    Page::factory()->create(['slug' => 'datenschutz']);

    // Ruling P26: ausserhalb der Praefixe der neuen Seite leitet der Fallback auf die Startseite.
    $this->get('/datenschutz')->assertRedirect('/');
});

it('escapes the title', function () {
    Page::factory()->published()->create(['slug' => 'x', 'title' => xss()]);

    assertEscaped($this->get('/x'));
});

it('lists footer pages', function () {
    Page::factory()->published()->inFooter()->create(['slug' => 'impressum', 'title' => 'Impressum', 'sort' => 1]);
    Page::factory()->published()->inFooter()->create(['slug' => 'kontakt', 'title' => 'Kontakt', 'sort' => 0]);
    Page::factory()->inFooter()->create(['slug' => 'datenschutz', 'title' => 'Datenschutz']);
    Page::factory()->published()->create(['slug' => 'community', 'title' => 'Community']);

    $this->get('/impressum')->assertOk()
        ->assertSee('aria-label="Intern"', false)
        ->assertSeeInOrder(['>Kontakt</a>', '>Impressum</a>', '>Team</a>'], false)
        ->assertDontSee('>Datenschutz</a>', false)
        ->assertDontSee('>Community</a>', false);
});

it('does not shadow other routes', function () {
    $this->get('/admin/login')->assertOk();
    $this->get('/up')->assertOk();
});

it('keeps reserved slugs out of the catch-all', function () {
    Page::factory()->published()->create(['slug' => 'serien', 'title' => 'Falsch']);

    $this->get('/serien')->assertNotFound()->assertDontSee('Falsch');
});

it('builds and resolves page urls', function () {
    $page = Page::factory()->published()->create(['slug' => 'kontakt']);
    $resolver = app(ContentResolver::class);

    expect(ContentUrl::for($page))->toBe('/kontakt')
        ->and($resolver->resolve('/kontakt')?->is($page))->toBeTrue()
        ->and($resolver->resolve('/serien'))->toBeNull()
        ->and($resolver->isPublic($page))->toBeTrue()
        ->and($resolver->isPublic(Page::factory()->create()))->toBeFalse()
        ->and($resolver->fallbackFor($page))->toBe('/');
});

it('seeds empty drafts once', function () {
    $this->seed(StructureSeeder::class);
    expect(Page::published()->count())->toBe(0);

    Page::where('slug', 'impressum')->update(['body' => '<p>Eigener Text</p>', 'is_published' => true]);
    $this->seed(StructureSeeder::class);

    expect(Page::count())->toBe(4)
        ->and(Page::where('slug', 'impressum')->value('body'))->toBe('<p>Eigener Text</p>')
        ->and(Page::where('slug', 'community')->value('show_in_footer'))->toBeFalse()
        ->and(Page::where('show_in_footer', true)->orderBy('sort')->pluck('slug')->all())->toBe(['impressum', 'datenschutz', 'kontakt']);
});
