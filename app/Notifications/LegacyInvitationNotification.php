<?php

namespace App\Notifications;

use App\Livewire\Auth\ResetPassword;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One-time invitation of a legacy member: same link mechanism as the reclaim mail (token of
 * the broker `reclaim`), but with a text about what stvc.de is today. It is a
 * ReclaimAccountNotification, so everything that handles that mail handles this one, too.
 *
 * As a test (stvc:invite-legacy-members --test) it goes to an arbitrary address with an
 * example nickname and a link that no token backs, so it can never reclaim a real account.
 */
class LegacyInvitationNotification extends ReclaimAccountNotification
{
    public const TEST_NAME = 'Beispiel-Nickname';

    public const TEST_TOKEN = 'TEST-nicht-einloesbar';

    /**
     * Mail for a placeholder link: not redeemable, marked as a test.
     */
    public static function test(): self
    {
        return new self(self::TEST_TOKEN, test: true);
    }

    public function __construct(#[\SensitiveParameter] string $token, public bool $test = false)
    {
        parent::__construct($token);
    }

    /**
     * @return list<string>
     */
    public function via(User|AnonymousNotifiable $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User|AnonymousNotifiable $notifiable): MailMessage
    {
        $name = $this->test ? self::TEST_NAME : $notifiable->name;
        $url = $this->test
            ? route('password.reset', ['token' => $this->token, 'email' => 'beispiel@example.invalid'])
            : ResetPassword::url($this->token, $notifiable);

        return (new MailMessage)
            ->subject(($this->test ? '[TEST] ' : '').'Dein Konto auf dem neuen stvc.de')
            ->markdown('mail.legacy-invitation', [
                'name' => $name,
                'url' => $url,
                'days' => intdiv((int) config('auth.passwords.reclaim.expire'), 60 * 24),
                'site' => (string) config('stvc.site.name'),
            ]);
    }
}
