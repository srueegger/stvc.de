<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ruling P11: after a confirmed email change the old address learns about it, with
 * the new address only masked, and where to turn if it was not the owner.
 */
class EmailChangedNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $maskedEmail) {}

    /**
     * "kirk@beispiel.de" → "k***@b***.de": first character of the local part and of
     * the domain, plus the top-level domain.
     */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $labels = explode('.', $domain);
        $tld = count($labels) > 1 ? '.'.end($labels) : '';

        return mb_substr($local, 0, 1).'***@'.mb_substr($domain, 0, 1).'***'.$tld;
    }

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
            ->subject("Deine E-Mail-Adresse bei {$site} wurde geändert")
            ->greeting('Hallo')
            ->line("Für dein Konto beim {$site} gilt ab sofort die E-Mail-Adresse {$this->maskedEmail}. Diese Adresse hier ist nicht mehr mit dem Konto verbunden.")
            ->line('Warst du das nicht? Wende dich an uns über die Kontaktseite, wir helfen dir, dein Konto zurückzubekommen.')
            ->action('Zur Kontaktseite', route('pages.show', 'kontakt'))
            ->salutation("Viele Grüsse, dein {$site}-Team");
    }
}
