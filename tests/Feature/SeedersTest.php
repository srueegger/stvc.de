<?php

use App\Models\ArchiveSection;
use App\Models\Series;
use App\Models\Universe;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\StructureSeeder;

it('seeds the structure idempotently', function () {
    $this->seed(StructureSeeder::class);
    $this->seed(StructureSeeder::class);

    expect(Universe::pluck('name')->sort()->values()->all())->toBe(['Star Trek', 'Weitere Sci-Fi'])
        ->and(ArchiveSection::pluck('title')->sort()->values()->all())
        ->toBe(['Jahresrückblicke', 'Kochrezepte', 'STVC-Geschichte', 'Technikcenter'])
        ->and(Series::count())->toBe(0);
});

it('does not create a role-less user and skips demo data outside local', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0)
        ->and(Universe::count())->toBe(2)
        ->and(Series::count())->toBe(0);
});

it('seeds demo data with team users and all publication statuses in local', function () {
    $this->app['env'] = 'local';
    config(['stvc.demo_password' => 'geheim-demo']);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoSeeder::class); // idempotent

    expect(User::role('admin')->count())->toBe(1)
        ->and(User::role('chefredaktion')->count())->toBe(1)
        ->and(User::role('redakteur')->count())->toBe(1)
        ->and(User::whereDoesntHave('roles')->count())->toBe(0)
        ->and(Series::where('title', 'like', '%Star Trek%')->exists())->toBeTrue()
        ->and(Series::count())->toBeGreaterThanOrEqual(2);

    foreach (['draft', 'in_review', 'scheduled', 'published', 'archived'] as $status) {
        expect(App\Models\Article::where('status', $status)->exists())->toBeTrue("article status {$status}");
    }
    foreach (App\Enums\ArticleType::cases() as $type) {
        expect(App\Models\Article::where('type', $type)->exists())->toBeTrue("article type {$type->value}");
    }
    expect(App\Models\ArchivePage::count())->toBeGreaterThanOrEqual(1)
        ->and(App\Models\Episode::count())->toBeGreaterThanOrEqual(2)
        ->and(App\Models\Character::count())->toBeGreaterThanOrEqual(1);
});
