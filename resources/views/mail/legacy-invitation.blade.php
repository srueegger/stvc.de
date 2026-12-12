<x-mail::message>
# Hallo {{ $name }}

Du hattest früher ein Konto in der Community des Star Trek Voyager Centers. Das STVC gibt es seit 2000 als ehrenamtliches Fanprojekt, und es hat eine neue Heimat: **stvc.de** ist neu aufgebaut worden, mit News, Rezensionen, Episodenguides und Hintergründen zu allen Star-Trek-Serien.

Dein Konto „{{ $name }}“ aus der alten Community ist übernommen worden und wartet auf dich. Setz mit dem Link ein neues Passwort, dann gehört es wieder dir und du bist gleich angemeldet. Dein Profil gibt es im neuen Mitgliederbereich, und weitere Community-Funktionen folgen.

<x-mail::button :url="$url">
Konto zurückholen
</x-mail::button>

Der Link ist {{ $days }} Tage gültig. Danach kannst du auf der Seite „Konto zurückholen“ jederzeit einen neuen anfordern. Möchtest du nicht mehr dabei sein, ignorier diese E-Mail: an deinem Konto ändert sich nichts, und diese Einladung kommt nicht noch einmal.

Viele Grüsse,<br>
dein {{ $site }}-Team
</x-mail::message>
