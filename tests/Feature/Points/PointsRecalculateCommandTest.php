<?php

use App\Import\Importers\MemberImporter;
use App\Models\MemberWarning;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->report = sys_get_temp_dir().'/points-report-'.uniqid().'.csv';
});

afterEach(function () {
    File::delete($this->report);
    Carbon::setTestNow();
});

/** Legacy account with a known formula result: 2 bonus points and rate 50 give 620 (3550.02 / 5.7238). */
function legacyMember(int $legacyCharacterPoints, array $attributes = []): User
{
    return User::factory()->legacyUnclaimed()->create($attributes + [
        'points' => 0,
        'bonus_points' => 2,
        'name' => 'Geheimname'.fake()->unique()->numberBetween(1, 99999),
        'activity_rate' => 50,
        'legacy_character_points' => $legacyCharacterPoints,
        'legacy_rank' => 'Kadett',
        'last_login_at' => now()->subDays(10),
    ]);
}

function legacyIdOf(User $user): string
{
    return (string) $user->legacyIds()->where('source', MemberImporter::SOURCE)->value('legacy_id');
}

it('reports matches and deviations without nicknames', function () {
    $equal = legacyMember(620);
    $small = legacyMember(625);   // |620 - 625| / 625 = 0.8 %
    $large = legacyMember(1000);  // 38 %

    $exit = Artisan::call('stvc:points-recalculate', ['--dry-run' => true, '--report' => $this->report]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Gleich: 1')
        ->and($output)->toContain('Abweichung bis 1 %: 1')
        ->and($output)->toContain('Abweichung über 1 %: 1')
        ->and($output)->toContain(legacyIdOf($large).': 620 statt 1000 (-380)');

    foreach ([$equal, $small, $large] as $user) {
        expect($output)->not->toContain($user->name);
    }

    $csv = file($this->report, FILE_IGNORE_NEW_LINES);
    expect($csv[0])->toBe('legacy_id,alt,neu,differenz')
        ->and($csv)->toContain(legacyIdOf($large).',1000,620,-380')
        ->and($csv)->toHaveCount(4)
        ->and(implode("\n", $csv))->not->toContain($large->name);
});

it('uses the imported activity rate and judges warnings at the last login', function () {
    // Gültige Verwarnung zum Zeitpunkt des letzten Logins: -5000 -> (3550.02 - 5000) < 0 -> 0 (aber max nicht negativ erzwungen).
    $withWarning = legacyMember(0, ['bonus_points' => 12, 'last_login_at' => now()->subDays(200)]);
    MemberWarning::factory()->create(['user_id' => $withWarning->id, 'issued_at' => now()->subDays(210)]);
    // Zum Login schon verfallen (über 91 Tage davor): zählt nicht.
    $expired = legacyMember(0, ['bonus_points' => 12, 'last_login_at' => now()->subDays(200)]);
    MemberWarning::factory()->create(['user_id' => $expired->id, 'issued_at' => now()->subDays(320)]);

    Artisan::call('stvc:points-recalculate', ['--dry-run' => true, '--report' => $this->report]);

    // 12 Bonuspunkte: (6000 + 2550 + 0.02 [- 5000]) / 5.7238 = 1494 bzw. 620.
    $csv = file($this->report, FILE_IGNORE_NEW_LINES);
    expect($csv)->toContain(legacyIdOf($withWarning).',0,620,620')
        ->and($csv)->toContain(legacyIdOf($expired).',0,1494,1494');
});

it('copies legacy values for unclaimed accounts and recalculates claimed ones', function () {
    $unclaimed = legacyMember(4321, ['rank' => 'Kadett', 'legacy_rank' => 'Lieutenant', 'character_points' => 0]);
    $noRank = legacyMember(10, ['rank' => 'Captain', 'legacy_rank' => null]);
    $claimed = User::factory()->claimed()->create([
        'points' => 0, 'bonus_points' => 23, 'character_points' => 0, 'rank' => 'Kadett',
        'legacy_character_points' => 100, 'last_login_at' => now()->subDay(),
    ]);
    $admin = User::factory()->withRole('admin')->create(['rank' => 'Kadett']);
    $anonymized = User::factory()->anonymized()->create(['character_points' => 77, 'rank' => 'Captain']);

    $this->artisan('stvc:points-recalculate', ['--report' => $this->report])->assertSuccessful();

    expect($unclaimed->fresh()->character_points)->toBe(4321)
        ->and($unclaimed->fresh()->rank)->toBe('Lieutenant')
        ->and($noRank->fresh()->character_points)->toBe(10)
        ->and($noRank->fresh()->rank)->toBe('Kadett')
        ->and($claimed->fresh()->character_points)->toBe(2009)
        ->and($claimed->fresh()->rank)->toBe('Fähnrich')
        ->and($admin->fresh()->rank)->toBe('Superuser')
        ->and($anonymized->fresh()->character_points)->toBe(77)
        ->and($anonymized->fresh()->rank)->toBe('Captain');
});

it('dry run changes nothing', function () {
    $unclaimed = legacyMember(4321, ['rank' => 'Kadett', 'legacy_rank' => 'Lieutenant', 'character_points' => 0]);
    $claimed = User::factory()->claimed()->create([
        'points' => 0, 'bonus_points' => 23, 'character_points' => 0, 'rank' => 'Kadett',
    ]);

    $this->artisan('stvc:points-recalculate', ['--dry-run' => true, '--report' => $this->report])->assertSuccessful();

    expect($unclaimed->fresh()->character_points)->toBe(0)
        ->and($unclaimed->fresh()->rank)->toBe('Kadett')
        ->and($claimed->fresh()->character_points)->toBe(0)
        ->and($claimed->fresh()->rank)->toBe('Kadett')
        ->and(file_exists($this->report))->toBeTrue();
});

it('treats a legacy value of zero as equal only when the new value is zero too', function () {
    $zero = legacyMember(0, ['bonus_points' => 0, 'activity_rate' => 0]); // 1 / 51 / 5.7238 -> 0
    $other = legacyMember(0);

    Artisan::call('stvc:points-recalculate', ['--dry-run' => true, '--report' => $this->report]);
    $output = Artisan::output();

    expect($output)->toContain('Gleich: 1')->and($output)->toContain('Abweichung über 1 %: 1');
});

it('lists at most the 20 largest deviations', function () {
    foreach (range(1, 22) as $i) {
        legacyMember(620 + $i * 10);
    }

    Artisan::call('stvc:points-recalculate', ['--dry-run' => true, '--report' => $this->report]);

    expect(substr_count(Artisan::output(), ' statt '))->toBe(20);
});
