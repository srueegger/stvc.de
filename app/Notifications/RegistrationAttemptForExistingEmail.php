<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the owner of an address someone tried to register again. The registration
 * page answers exactly as for a new address, so only the owner learns about it.
 * Queued like VerifyMemberEmail, so both registration branches take the same time.
 */
class RegistrationAttemptForExistingEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = url('/konto-zurueckholen');
        $site = (string) config('stvc.site.name');

        $message = (new MailMessage)
            ->subject("Du hast schon ein Konto bei {$site}")
            ->greeting("Hallo {$notifiable->name}")
            ->line("Gerade hat jemand versucht, mit deiner E-Mail-Adresse ein neues Konto bei {$site} anzulegen. Zu dieser Adresse gibt es bereits dein Konto mit dem Nickname „{$notifiable->name}“, deshalb haben wir kein zweites angelegt.");

        $message = $notifiable->isLegacyUnclaimed()
            ? $message->line('Dein Konto stammt noch aus der alten Community. Hol es zurück, dann kannst du ein neues Passwort setzen und es wieder nutzen.')
                ->action('Konto zurückholen', $url)
            : $message->line('Hast du dein Passwort vergessen? Dann kannst du hier ein neues setzen.')
                ->action('Passwort vergessen', $url);

        return $message
            ->line('Warst du das nicht? Dann kannst du diese E-Mail einfach ignorieren, an deinem Konto ändert sich nichts.')
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
