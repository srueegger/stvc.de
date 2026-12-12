<?php

namespace App\Notifications;

use App\Livewire\Auth\ResetPassword;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Link for an unreclaimed legacy account, with a token of the broker `reclaim`
 * (7 days). Sent by the request page, the backend (Task 8) and the invitation
 * (Task 9). Queued like all member mails (no timing oracle).
 */
class ReclaimAccountNotification extends Notification implements ShouldQueue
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
        $days = intdiv((int) config('auth.passwords.reclaim.expire'), 60 * 24);

        return (new MailMessage)
            ->subject('Willkommen zurück auf stvc.de')
            ->greeting("Hallo {$notifiable->name}")
            ->line("Willkommen zurück auf stvc.de! Dein Konto „{$notifiable->name}“ aus der alten Community wartet auf dich. Setz über den Link ein neues Passwort, dann gehört es wieder dir und du bist gleich angemeldet.")
            ->action('Konto zurückholen', ResetPassword::url($this->token, $notifiable))
            ->line("Der Link ist {$days} Tage gültig. Hast du nichts angefordert? Dann kannst du diese E-Mail ignorieren, an deinem Konto ändert sich nichts.")
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
