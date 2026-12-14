<?php

namespace App\Console\Commands;

use App\Import\Importers\MemberImporter;
use App\Models\LegacyId;
use App\Models\User;
use App\Points\CharacterPoints;
use App\Points\MemberStanding;
use App\Points\Ranks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Starting standing of the points system and its check against the legacy values.
 *
 * Every non-anonymized legacy member gets the character points the formula yields for the
 * state at the last login. As the activity rate the imported legacy rate (users.activity_rate)
 * is used: the exported statistics do not reflect the state at the last login, the stored rate
 * does. The warning window (91 days, is_active) is judged relative to last_login_at (fallback:
 * legacy_registered_at / created_at). The result is compared with legacy_character_points.
 *
 * Without --dry-run the standing is written (E6): unclaimed legacy accounts get a copy of the
 * legacy values, claimed accounts and members without a legacy account are recalculated by
 * MemberStanding. Anonymized accounts stay untouched. No points are booked, no statistics change.
 * Output and CSV contain legacy IDs and numbers only, never personal data.
 */
#[Signature('stvc:points-recalculate {--dry-run : Nichts speichern, nur vergleichen} {--report=storage/app/points-report.csv : Pfad der CSV (relativ zum Projekt)}')]
#[Description('Startstand der Charakterpunkte berechnen und gegen die Altwerte prüfen')]
class PointsRecalculateCommand extends Command
{
    private const CHUNK = 2000;

    private const TOP = 20;

    /** Relative deviation (of the legacy value) up to which a difference counts as small. */
    private const SMALL = 0.01;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $path = $this->reportPath();

        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0775, true) && ! is_dir(dirname($path))) {
            $this->error('Der Ordner für den Bericht kann nicht angelegt werden.');

            return self::FAILURE;
        }

        $handle = fopen($path, 'w');

        if ($handle === false) {
            $this->error('Der Bericht kann nicht geschrieben werden.');

            return self::FAILURE;
        }

        fputcsv($handle, ['legacy_id', 'alt', 'neu', 'differenz'], ',', '"', '');

        $equal = $small = $large = $written = 0;
        /** @var list<array{id: string, old: int, new: int, diff: int}> $top */
        $top = [];

        User::query()
            ->whereNull('anonymized_at')
            ->chunkById(self::CHUNK, function (Collection $users) use ($dryRun, $handle, &$equal, &$small, &$large, &$written, &$top): void {
                $legacyIds = $this->legacyIds($users);

                foreach ($users as $user) {
                    /** @var User $user */
                    $legacyId = $legacyIds[$user->id] ?? null;

                    if ($legacyId !== null) {
                        $old = (int) $user->legacy_character_points;
                        $new = $this->legacyStyle($user);
                        $diff = $new - $old;

                        match (true) {
                            $diff === 0 => $equal++,
                            $old !== 0 && abs($diff) / $old <= self::SMALL => $small++,
                            default => $large++,
                        };

                        fputcsv($handle, [$legacyId, $old, $new, $diff], ',', '"', '');

                        if ($diff !== 0) {
                            $top[] = ['id' => $legacyId, 'old' => $old, 'new' => $new, 'diff' => $diff];
                            usort($top, fn (array $a, array $b) => abs($b['diff']) <=> abs($a['diff']));
                            $top = array_slice($top, 0, self::TOP);
                        }
                    }

                    if (! $dryRun) {
                        $this->store($user);
                        $written++;
                    }
                }
            });

        fclose($handle);

        $this->info("Gleich: {$equal}");
        $this->info("Abweichung bis 1 %: {$small}");
        $this->info("Abweichung über 1 %: {$large}");

        if ($top !== []) {
            $this->line('Grösste Abweichungen (Alt-ID, neuer und alter Wert, Differenz):');

            foreach ($top as $row) {
                $this->line(sprintf('%s: %d statt %d (%+d)', $row['id'], $row['new'], $row['old'], $row['diff']));
            }
        }

        $this->line($dryRun ? 'Trockenlauf: nichts gespeichert.' : "{$written} Mitglieder gespeichert.");
        $this->line("Bericht: {$path}");

        return self::SUCCESS;
    }

    /** Character points as the legacy system would have computed them at the last login. */
    private function legacyStyle(User $user): int
    {
        $at = $user->last_login_at ?? $user->legacy_registered_at ?? $user->created_at ?? now();

        return CharacterPoints::calculate($user, (float) $user->activity_rate, $at);
    }

    private function store(User $user): void
    {
        if ($user->isLegacyUnclaimed()) {
            $user->forceFill([
                'character_points' => (int) $user->legacy_character_points,
                'rank' => $user->legacy_rank ?: Ranks::for(0, null),
            ])->saveQuietly();

            return;
        }

        MemberStanding::refresh($user);
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<int, string> legacy ID by user ID
     */
    private function legacyIds(Collection $users): array
    {
        return LegacyId::query()
            ->where('source', MemberImporter::SOURCE)
            ->where('model_type', (new User)->getMorphClass())
            ->whereIn('model_id', $users->modelKeys())
            ->pluck('legacy_id', 'model_id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    private function reportPath(): string
    {
        $path = (string) $this->option('report');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
