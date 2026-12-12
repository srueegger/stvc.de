<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Import\Legacy\LegacyText;
use App\Members\AvatarFiles;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * stvc.users (old community) → User (is_legacy) with Profile and avatar.
 *
 * Accounts are created without password, verification and claim; legacy admin and
 * forum moderator flags are only noted in pending_roles. Not taken over: passwords,
 * ip, body data, gender, reset tokens and all chat, quarter, lotto and TrekCards fields.
 * Members listed in users_geloescht are skipped, so are nicknames of existing accounts
 * that are not mapped to the legacy row, except a team account with the same address:
 * it is merged with the legacy account (ruling P6). Reclaimed or anonymized
 * accounts are never overwritten. Warnings name the legacy id only, never an address or nickname.
 */
class MemberImporter extends Importer
{
    public const SOURCE = 'stvc.users';

    public const CONNECTION = 'legacy_community';

    /** Avatar files: community/graphics/usergraphics/<nickname>.<ext>, first extension wins. */
    private const AVATAR_FOLDER = 'community/graphics/usergraphics';

    private const AVATAR_EXTENSIONS = ['jpg', 'png', 'gif'];

    /** Default homepage of the old profile form (not entered by the member). */
    private const DEFAULT_HOMEPAGE = 'http://www.voyager-center.de/index.stvc';

    private const COLUMNS = [
        'id', 'nickname', 'email', 'alter_angabe', 'wohnort', 'hobbies', 'serie', 'film',
        'charakter', 'musikangabe', 'homepage', 'homepagename', 'motto', 'punkte',
        'bonuspunkte', 'familiepunkte', 'aktivitaetsquote', 'charakterpunkte', 'rang',
        'zeit', 'letzterlogin', 'administration', 'forummoderation',
    ];

    private ImportReport $report;

    /** @var array<string, string>|null lower-case file name (bytes) => file name */
    private ?array $avatarFiles = null;

    public function key(): string
    {
        return 'members';
    }

    public function run(ImportReport $report): void
    {
        $this->report = $report;
        $this->avatarFiles = null;

        $deleted = $this->deletedNicknames();
        $emails = $this->emailsById($deleted);

        foreach ($this->community()->table('users')->select(self::COLUMNS)->lazyById() as $row) {
            $this->importRow($row, $deleted, $emails[(int) $row->id] ?? null);
        }
    }

    /**
     * @param  array<string, true>  $deleted
     */
    private function importRow(object $row, array $deleted, ?string $email): void
    {
        $id = (int) $row->id;
        $ref = "users:{$id}";
        $nickname = LegacyNickname::decode($row->nickname);

        if ($nickname === null) {
            $this->report->skipped($this->key(), 'ohne_nickname');

            return;
        }

        if (isset($deleted[LegacyNickname::normalize((string) $row->nickname)])) {
            $this->report->skipped($this->key(), 'geloescht');

            return;
        }

        $existing = User::findByLegacy(self::SOURCE, $id);

        if ($existing !== null && ($existing->isClaimed() || $existing->isAnonymized())) {
            $this->report->skipped($this->key(), $existing->isAnonymized() ? 'anonymisiert' : 'zurueckgeholt');

            return;
        }

        // Same rule as users.name itself: its collation (case-insensitive, accents count).
        $holder = $existing === null ? User::query()->where('name', $nickname)->first() : null;

        if ($holder !== null) {
            $this->collision($holder, $row, $nickname, $ref);

            return;
        }

        if ($email !== null && User::query()->where('email', $email)->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->exists()) {
            $this->report->warn($this->key(), $ref, 'E-Mail-Adresse gehoert einem anderen Konto, nicht uebernommen');
            $email = null;
        }

        $profile = $this->profileValues($row, $ref);
        $rank = LegacyText::plain($row->rang);
        $this->warnRemovedEmails($this->report, $ref);

        $this->upsertByLegacy(User::class, self::SOURCE, $id, function (User $user) use ($row, $nickname, $email, $rank) {
            $user->forceFill([
                'name' => $nickname,
                'email' => $email,
                'password' => null,
                'email_verified_at' => null,
                'claimed_at' => null,
                'is_legacy' => true,
                ...$this->legacyValues($row, $rank),
            ]);
        }, function (User $user) use ($profile, $nickname, $ref): bool {
            $model = $user->profile ?? new Profile(['user_id' => $user->getKey()]);
            $model->fill($profile);
            $changed = ! $model->exists || $model->isDirty();

            if ($changed) {
                $model->save();
            }

            return $this->attachAvatar($user, $nickname, $ref) || $changed;
        });
    }

    /**
     * The nickname is taken by an account that is not mapped to this legacy row.
     * A team account with the same (normalized) address is the same person (ruling P6):
     * the legacy account is merged into it. Otherwise the legacy account is skipped.
     */
    private function collision(User $holder, object $row, string $nickname, string $ref): void
    {
        $email = mb_strtolower(trim((string) $row->email));

        if ($holder->is_legacy) {
            $this->report->warn($this->key(), $ref, 'Nickname kollidiert mit einem anderen Altkonto, nicht importiert');
            $this->report->skipped($this->key(), 'nickname_altkonto');

            return;
        }

        if (! $holder->isTeamMember() || $email === '' || $email !== mb_strtolower(trim((string) $holder->email))) {
            $this->report->warn($this->key(), $ref, 'Nickname gehoert einem bestehenden Konto, Altkonto nicht importiert');
            $this->report->skipped($this->key(), 'nickname_vergeben');

            return;
        }

        $profile = $this->profileValues($row, $ref);
        $rank = LegacyText::plain($row->rang);
        $this->warnRemovedEmails($this->report, $ref);

        try {
            DB::transaction(function () use ($holder, $row, $profile, $rank, $nickname, $ref) {
                // Name, address, password, verification and roles stay as they are.
                $holder->forceFill([
                    ...$this->legacyValues($row, $rank),
                    'is_legacy' => true,
                    'claimed_at' => $holder->claimed_at ?? now(),
                ])->save();
                $holder->assignLegacyId(self::SOURCE, (int) $row->id);

                if ($holder->profile === null) {
                    Profile::query()->create(['user_id' => $holder->getKey(), ...$profile]);
                }

                if ($holder->getFirstMedia('avatar') === null) {
                    $this->attachAvatar($holder, $nickname, $ref);
                }
            });
        } catch (Throwable $e) {
            $this->report->error($this->key(), $ref, $e);

            return;
        }

        $this->report->updated($this->key());
        $this->report->metric($this->key(), 'mit_teamkonto_zusammengefuehrt', 1);
    }

    /**
     * Legacy figures, dates and pending roles (shared by import and merge).
     *
     * @return array<string, mixed>
     */
    private function legacyValues(object $row, ?string $rank): array
    {
        return [
            'legacy_registered_at' => LegacyText::timestamp($row->zeit),
            'last_login_at' => LegacyText::timestamp($row->letzterlogin),
            'points' => max(0, (int) $row->punkte),
            'bonus_points' => max(0, (int) $row->bonuspunkte),
            'family_points' => max(0, (int) $row->familiepunkte),
            'activity_rate' => max(0, (int) round((float) $row->aktivitaetsquote)),
            'legacy_character_points' => max(0, (int) $row->charakterpunkte),
            'legacy_rank' => $rank,
            'pending_roles' => $this->pendingRoles($row),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profileValues(object $row, string $ref): array
    {
        $homepage = LegacyText::decode($row->homepage);
        $homepage = $homepage === null ? null : trim($homepage);

        if ($homepage === self::DEFAULT_HOMEPAGE || $homepage === '' || filter_var($homepage, FILTER_VALIDATE_URL) === false || ! preg_match('#^https?://#i', (string) $homepage)) {
            $homepage = null;
        }

        return [
            'birthday' => $this->birthday($row, $ref),
            'location' => LegacyText::plain($row->wohnort),
            'hobbies' => LegacyText::plain($row->hobbies),
            'favorite_series' => LegacyText::plain($row->serie),
            'favorite_film' => LegacyText::plain($row->film),
            'favorite_character' => LegacyText::plain($row->charakter),
            'favorite_music' => LegacyText::plain($row->musikangabe),
            'homepage_url' => $homepage,
            'homepage_name' => $homepage === null ? null : LegacyText::plain($row->homepagename),
            'motto' => LegacyText::plain($row->motto),
        ];
    }

    /**
     * alter_angabe is a DATE ("0000-00-00" when unset). On registration the old site stored
     * the registration day, so only dates before the registration day count as birthday.
     */
    private function birthday(object $row, string $ref): ?string
    {
        $value = $row->alter_angabe === null ? '' : trim((string) $row->alter_angabe);

        if ($value === '') {
            return null;
        }

        $registered = LegacyText::timestamp($row->zeit)?->startOfDay();

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)
            && (int) $m[1] >= 1900
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $date = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, config('app.timezone'));

            if ($date->isPast() && ($registered === null || $date->lessThan($registered))) {
                return $date->format('Y-m-d');
            }
        }

        $this->report->warn($this->key(), $ref, 'Geburtsdatum ungueltig oder Platzhalter, nicht uebernommen');

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function pendingRoles(object $row): ?array
    {
        $roles = [];

        if ((string) $row->administration === '1') {
            $roles[] = 'admin';
        }

        if ((string) $row->forummoderation === '1') {
            $roles[] = 'moderator';
        }

        return $roles === [] ? null : $roles;
    }

    /**
     * Attaches the legacy avatar unless the user already has it with the same content hash.
     * Returns true when the avatar was (re)placed.
     */
    private function attachAvatar(User $user, string $nickname, string $ref): bool
    {
        $root = config('stvc.legacy.public_html');
        $path = $this->avatarPath($nickname);

        if ($path === null || ! is_string($root)) {
            return false;
        }

        $absolute = rtrim($root, '/').'/'.$path;
        $hash = @sha1_file($absolute);

        if ($hash === false) {
            $this->report->warn($this->key(), $ref, 'Avatar nicht lesbar');

            return false;
        }

        $current = $user->getFirstMedia('avatar');

        if ($current instanceof Media && $current->getCustomProperty('legacy_path') === $path && $current->getCustomProperty('legacy_hash') === $hash) {
            return false;
        }

        try {
            // P13: random file and media name, never the nickname of the legacy file.
            AvatarFiles::prepare($user->addMedia($absolute), pathinfo($absolute, PATHINFO_EXTENSION))
                ->preservingOriginal()
                ->withCustomProperties(['legacy_path' => $path, 'legacy_hash' => $hash])
                ->toMediaCollection('avatar');
        } catch (Throwable $e) {
            // Neither path nor exception message: both contain the nickname.
            $this->report->warn($this->key(), $ref, 'Avatar nicht importiert ('.class_basename($e).')');

            return false;
        }

        return true;
    }

    /**
     * Path of the avatar relative to public_html; file names compared case-insensitively.
     */
    private function avatarPath(string $nickname): ?string
    {
        $files = $this->avatarFiles();
        // File names on the old server may be UTF-8 or Windows-1252 bytes.
        $bases = array_unique([strtolower($nickname), strtolower(mb_convert_encoding($nickname, 'Windows-1252', 'UTF-8'))]);

        foreach (self::AVATAR_EXTENSIONS as $extension) {
            foreach ($bases as $base) {
                if (isset($files["{$base}.{$extension}"])) {
                    return self::AVATAR_FOLDER.'/'.$files["{$base}.{$extension}"];
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function avatarFiles(): array
    {
        if ($this->avatarFiles !== null) {
            return $this->avatarFiles;
        }

        $root = config('stvc.legacy.public_html');
        $dir = is_string($root) && $root !== '' ? rtrim($root, '/').'/'.self::AVATAR_FOLDER : null;
        $files = [];

        if ($dir === null || ! is_dir($dir)) {
            $this->report->warn($this->key(), 'users', 'Avatarordner fehlt, keine Avatare importiert');

            return $this->avatarFiles = [];
        }

        foreach (scandir($dir) ?: [] as $file) {
            if (is_file("{$dir}/{$file}")) {
                $files[strtolower($file)] ??= $file;
            }
        }

        return $this->avatarFiles = $files;
    }

    /**
     * @return array<string, true> lower-case nicknames of deleted members
     */
    private function deletedNicknames(): array
    {
        $deleted = [];

        foreach ($this->community()->table('users_geloescht')->select(['id', 'nickname'])->lazyById() as $row) {
            $nickname = LegacyNickname::decode($row->nickname);

            if ($nickname !== null) {
                $deleted[LegacyNickname::normalize((string) $row->nickname)] = true;
            }
        }

        return $deleted;
    }

    /**
     * Normalized address per legacy id: invalid ones are dropped, a duplicate goes to the
     * account with the latest letzterlogin (tie: lowest id). Warns per affected legacy id.
     *
     * @param  array<string, true>  $deleted
     * @return array<int, string>
     */
    private function emailsById(array $deleted): array
    {
        $candidates = [];

        foreach ($this->community()->table('users')->select(['id', 'nickname', 'email', 'letzterlogin'])->lazyById() as $row) {
            $nickname = LegacyNickname::decode($row->nickname);
            $email = mb_strtolower(trim((string) $row->email));

            if ($nickname === null || isset($deleted[LegacyNickname::normalize((string) $row->nickname)]) || $email === '') {
                continue;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->report->warn($this->key(), "users:{$row->id}", 'E-Mail-Adresse ungueltig, nicht uebernommen');

                continue;
            }

            $candidates[$email][] = ['id' => (int) $row->id, 'login' => (int) $row->letzterlogin];
        }

        $emails = [];

        foreach ($candidates as $email => $accounts) {
            usort($accounts, fn (array $a, array $b) => [$b['login'], $a['id']] <=> [$a['login'], $b['id']]);
            $emails[$accounts[0]['id']] = $email;

            foreach (array_slice($accounts, 1) as $loser) {
                $this->report->warn($this->key(), "users:{$loser['id']}", 'E-Mail-Adresse doppelt, an das Konto mit dem juengsten Login vergeben');
            }
        }

        return $emails;
    }

    private function community(): Connection
    {
        return DB::connection(self::CONNECTION);
    }
}
