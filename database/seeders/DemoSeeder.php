<?php

namespace Database\Seeders;

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use App\Models\User;
use App\Publishing\PublicationStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Demo-Daten für die lokale Entwicklung. Nie in Produktion ausführen
 * (DatabaseSeeder ruft ihn nur in der Umgebung "local" auf).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DemoSeeder läuft nur in der lokalen Umgebung.');

            return;
        }

        $this->call(StructureSeeder::class);

        $users = $this->teamUsers();

        if (Series::where('title', 'Star Trek: Deep Space Nine')->exists()) {
            return;
        }

        $this->series($users['redakteur']);
        $this->articles($users['redakteur']);

        ArchivePage::factory()->published()->create([
            'archive_section_id' => ArchiveSection::where('slug', 'technikcenter')->value('id'),
            'title' => 'Das Warpantrieb-Prinzip',
            'created_by' => $users['chefredaktion']->id,
        ]);
    }

    /**
     * @return array<string, User>
     */
    private function teamUsers(): array
    {
        $users = [];

        foreach ([
            'admin' => ['admin@stvc.test', 'Demo Admin'],
            'chefredaktion' => ['chef@stvc.test', 'Demo Chefredaktion'],
            'redakteur' => ['redakteur@stvc.test', 'Demo Redakteur'],
        ] as $role => [$email, $name]) {
            $user = User::firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make(config('stvc.demo_password')),
                'email_verified_at' => now(),
            ]);
            $user->syncRoles(Role::findOrCreate($role, 'web'));
            $users[$role] = $user;
        }

        return $users;
    }

    private function series(User $creator): void
    {
        $trek = Universe::where('slug', 'star-trek')->firstOrFail();
        $other = Universe::where('slug', 'weitere-sci-fi')->firstOrFail();

        $definitions = [
            [$trek, 'Star Trek: Deep Space Nine', 'DS9', 1993, ['Captain Benjamin Sisko', 'Major Kira Nerys']],
            [$other, 'Farscape', 'FS', 1999, ['John Crichton', 'Aeryn Sun']],
        ];

        foreach ($definitions as [$universe, $title, $short, $year, $characters]) {
            $series = Series::factory()->create([
                'universe_id' => $universe->id,
                'title' => $title,
                'short_title' => $short,
                'year_start' => $year,
            ]);

            $season = Season::factory()->create(['series_id' => $series->id, 'number' => 1]);

            $states = ['published', 'published', 'inReview', 'draft'];
            foreach ($states as $i => $state) {
                Episode::factory()->{$state}()->create([
                    'series_id' => $series->id,
                    'season_id' => $season->id,
                    'number_in_season' => $i + 1,
                    'number_overall' => $i + 1,
                    'created_by' => $creator->id,
                ]);
            }

            foreach ($characters as $name) {
                Character::factory()->published()->create(['name' => $name])->series()->attach($series);
            }
        }
    }

    private function articles(User $creator): void
    {
        $rows = [
            [ArticleType::News, PublicationStatus::Published, 'Neue Staffel angekündigt'],
            [ArticleType::Focus, PublicationStatus::Published, 'Fokus: Die Föderation im Wandel'],
            [ArticleType::Review, PublicationStatus::Published, 'Rezension: Ein starker Auftakt'],
            [ArticleType::Special, PublicationStatus::Published, 'Special: 30 Jahre Raumstation'],
            [ArticleType::News, PublicationStatus::Draft, 'Entwurf: Neues vom Set'],
            [ArticleType::News, PublicationStatus::InReview, 'Zur Prüfung: Interview mit dem Showrunner'],
            [ArticleType::News, PublicationStatus::Scheduled, 'Geplant: Trailer-Premiere'],
            [ArticleType::Focus, PublicationStatus::Archived, 'Archiviert: Rückblick auf alte Zeiten'],
        ];

        foreach ($rows as [$type, $status, $title]) {
            Article::factory()->create([
                'type' => $type,
                'title' => $title,
                'status' => $status,
                'created_by' => $creator->id,
                'submitted_at' => $status === PublicationStatus::InReview ? now() : null,
                'published_at' => match ($status) {
                    PublicationStatus::Published, PublicationStatus::Archived => now()->subDays(3),
                    PublicationStatus::Scheduled => now()->addDays(2),
                    default => null,
                },
            ]);
        }
    }
}
