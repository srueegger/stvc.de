<?php

namespace App\Notifications;

use App\Livewire\Auth\ResetPassword;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Passwort vergessen" for an account with its own password (broker `users`, 60 minutes).
 * Queued: the request page answers in the same time whether an account exists or not.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $site = (string) config('stvc.site.name');
        $minutes = (int) config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Neues Passwort für dein Konto')
            ->greeting("Hallo {$notifiable->name}")
            ->line("Du hast ein neues Passwort für dein Konto bei {$site} angefordert. Über den Link setzt du es und bist gleich angemeldet.")
            ->action('Neues Passwort setzen', ResetPassword::url($this->token, $notifiable))
            ->line("Der Link ist {$minutes} Minuten gültig. Hast du nichts angefordert? Dann kannst du diese E-Mail ignorieren, dein Passwort bleibt unverändert.")
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
