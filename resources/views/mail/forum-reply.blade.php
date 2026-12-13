<x-mail::message>
# Hallo {{ $name }}

{{ $author }} hat im Thema „{{ $title }}“ geantwortet:

<x-mail::panel>
{{ $excerpt }}
</x-mail::panel>

<x-mail::button :url="$url">
Zur Antwort
</x-mail::button>

Weitere Antworten melden wir dir erst wieder, wenn du das Thema besucht hast.

Viele Grüsse,<br>
dein {{ $site }}-Team

<x-slot:subcopy>
Keine E-Mails mehr zu diesem Thema? [Benachrichtigung abbestellen]({{ $unsubscribeUrl }})
</x-slot:subcopy>
</x-mail::message>
