<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the owner of an address another member tried to switch to. The
 * settings page answers exactly as for a free address, so only the owner learns
 * about it. Queued like ConfirmNewEmail.
 */
class EmailChangeAttemptForExistingEmail extends Notification implements ShouldQueue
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
        $site = (string) config('stvc.site.name');

        return (new MailMessage)
            ->subject("Versuch, deine E-Mail-Adresse bei {$site} zu übernehmen")
            ->greeting("Hallo {$notifiable->name}")
            ->line("Gerade hat jemand versucht, deine E-Mail-Adresse für ein anderes Konto bei {$site} einzutragen. Die Adresse gehört weiter zu deinem Konto, wir haben nichts geändert.")
            ->line('Warst du das selbst mit einem zweiten Konto? Dann ist alles in Ordnung. Sonst kannst du diese E-Mail ignorieren.')
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
