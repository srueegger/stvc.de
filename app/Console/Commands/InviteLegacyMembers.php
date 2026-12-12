<?php

namespace App\Console\Commands;

use App\Models\MemberInvitation;
use App\Models\User;
use App\Notifications\LegacyInvitationNotification;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Throwable;

class InviteLegacyMembers extends Command
{
    protected $signature = 'stvc:invite-legacy-members
        {--since-login-year= : Nur Konten mit letztem Login ab dem 1.1. dieses Jahres}
        {--limit=100 : Höchstzahl Einladungen pro Lauf}
        {--test= : Eine Test-Einladung mit Beispiel-Nickname an diese Adresse (kein Token, kein Protokoll)}
        {--dry-run : Nur zählen, nichts versenden}';

    protected $description = 'Lädt nicht zurückgeholte Altmitglieder per Mail ein (Versand gesperrt, solange STVC_INVITATIONS_ENABLED nicht true ist)';

    public function handle(): int
    {
        // The output shows numbers only, never addresses or nicknames.
        if (filled($this->option('test')) && ! $this->option('dry-run')) {
            return $this->sendTest((string) $this->option('test'));
        }

        $year = $this->option('since-login-year');

        if (filled($year) && (! ctype_digit((string) $year) || (int) $year < 1990 || (int) $year > (int) now()->format('Y'))) {
            $this->error('--since-login-year braucht ein Jahr zwischen 1990 und heute.');

            return self::FAILURE;
        }

        $limit = $this->option('limit');

        if (! ctype_digit((string) $limit) || (int) $limit < 1) {
            $this->error('--limit braucht eine ganze Zahl ab 1.');

            return self::FAILURE;
        }

        $query = $this->recipients(filled($year) ? (int) $year : null);

        if ($this->option('dry-run')) {
            $open = (clone $query)->count();
            $this->info("Offene Einladungen: {$open}, im nächsten Lauf: ".min($open, (int) $limit));

            return self::SUCCESS;
        }

        if (config('stvc.community.invitations_enabled') !== true) {
            $this->error('Versand gesperrt: STVC_INVITATIONS_ENABLED ist nicht true. Nichts wurde gesendet.');

            return self::FAILURE;
        }

        [$sent, $aborted] = $this->send($query, (int) $limit);

        if ($aborted) {
            $this->error("Abgebrochen nach einem Fehler beim Einreihen. Bis dahin versendet: {$sent}");

            return self::FAILURE;
        }

        $this->info("Einladungen versendet: {$sent}");

        return self::SUCCESS;
    }

    /**
     * Unreclaimed, not anonymized legacy accounts with an address and without an invitation.
     *
     * @return Builder<User>
     */
    private function recipients(?int $sinceLoginYear): Builder
    {
        return User::query()
            ->where('is_legacy', true)
            ->whereNull('claimed_at')
            ->whereNull('anonymized_at')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereDoesntHave('invitation')
            ->when($sinceLoginYear !== null, fn (Builder $q) => $q->where('last_login_at', '>=', "{$sinceLoginYear}-01-01 00:00:00"))
            ->orderBy('id');
    }

    /**
     * @param  Builder<User>  $query
     * @return array{int, bool} Number sent, and whether the run was aborted by an error
     */
    private function send(Builder $query, int $limit): array
    {
        $broker = Password::broker('reclaim');
        $sent = 0;

        foreach ($query->limit($limit)->get() as $user) {
            // Log first: the unique user_id also stops a second, parallel run from mailing the
            // same account. createToken() does not use the broker's throttle (300 s), which only
            // guards sendResetLink().
            if (! MemberInvitation::query()->insertOrIgnore(['user_id' => $user->id, 'sent_at' => now()])) {
                continue;
            }

            try {
                $user->notify(new LegacyInvitationNotification($broker->createToken($user)));
            } catch (Throwable $e) {
                // Not sent: release the account for the next run (deleteToken also drops an
                // earlier token of the account, which createToken replaced anyway); report
                // without the address.
                MemberInvitation::query()->where('user_id', $user->id)->delete();
                $broker->deleteToken($user);
                $this->error('Fehler: '.class_basename($e));

                return [$sent, true];
            }

            $sent++;
        }

        return [$sent, false];
    }

    private function sendTest(string $address): int
    {
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('--test braucht eine gültige E-Mail-Adresse.');

            return self::FAILURE;
        }

        // On-demand notifiable: no account, no token, no log. The link is a placeholder.
        Notification::route('mail', $address)->notify(LegacyInvitationNotification::test());
        $this->info('Test-Einladung versendet: 1');

        return self::SUCCESS;
    }
}
