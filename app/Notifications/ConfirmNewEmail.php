<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a new address a member wants to use. The address becomes active only
 * through the link (AccountEmailController). Queued, so a taken address
 * (EmailChangeAttemptForExistingEmail instead) answers in the same time.
 */
class ConfirmNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('stvc.site.name');

        return (new MailMessage)
            ->subject('Bitte bestätige deine neue E-Mail-Adresse')
            ->greeting('Hallo')
            ->line("Für dein Konto beim {$site} soll künftig diese E-Mail-Adresse gelten. Bitte bestätige das über den Link. Bis dahin bleibt deine bisherige Adresse aktiv.")
            ->action('Neue Adresse bestätigen', $this->url)
            ->line('Der Link ist 60 Minuten gültig und funktioniert, solange du angemeldet bist. Hast du das nicht angefordert? Dann kannst du diese E-Mail ignorieren.')
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
