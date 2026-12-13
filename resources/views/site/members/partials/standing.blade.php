{{-- Charakterpunkte und Punkte im Profil. Nur eingebunden, wenn der Presenter sie liefert
     (nicht zurückgeholte Altkonten zeigen nur den Rang). --}}
<div class="flex flex-col gap-0.5" data-test="member-character-points">
    <dt class="text-sm text-muted">Charakterpunkte</dt>
    <dd class="m-0 font-semibold">{{ number_format($profile['character_points'], 0, ',', '.') }}</dd>
</div>
<div class="flex flex-col gap-0.5" data-test="member-points">
    <dt class="text-sm text-muted">Punkte</dt>
    <dd class="m-0 font-semibold">{{ number_format($profile['points'], 0, ',', '.') }}</dd>
</div>
