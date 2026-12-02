<?php

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Series;
use App\Models\Universe;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\Hash;

it('seeds the structure idempotently', function () {
    $this->seed(StructureSeeder::class);
    $this->seed(StructureSeeder::class);

    expect(Universe::pluck('name')->sort()->values()->all())->toBe(['Star Trek', 'Weitere Sci-Fi'])
        ->and(ArchiveSection::pluck('title')->sort()->values()->all())
        ->toBe(['Jahresrückblicke', 'Kochrezepte', 'STVC-Geschichte', 'Technikcenter'])
        ->and(ArchiveSection::pluck('slug')->sort()->values()->all())
        ->toBe(['jahresrueckblicke', 'kochrezepte', 'stvc-geschichte', 'technikcenter'])
        ->and(Universe::pluck('slug')->sort()->values()->all())->toBe(['star-trek', 'weitere-sci-fi'])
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

    expect(Hash::check('geheim-demo', User::where('email', 'admin@stvc.test')->value('password')))->toBeTrue()
        ->and(Character::whereDoesntHave('series')->count())->toBe(0);

    foreach (['draft', 'in_review', 'scheduled', 'published', 'archived'] as $status) {
        expect(Article::where('status', $status)->exists())->toBeTrue("article status {$status}");
    }
    foreach (ArticleType::cases() as $type) {
        expect(Article::where('type', $type)->exists())->toBeTrue("article type {$type->value}");
    }
    expect(ArchivePage::count())->toBeGreaterThanOrEqual(1)
        ->and(Episode::count())->toBeGreaterThanOrEqual(2)
        ->and(Character::count())->toBeGreaterThanOrEqual(1);
});

it('refuses to run DemoSeeder outside the local environment', function () {
    $this->app['env'] = 'production';

    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(0)->and(Series::count())->toBe(0);
});
