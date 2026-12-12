@php
    $visibilityOptions = ['private' => 'Nur ich', 'members' => 'Angemeldete Mitglieder', 'public' => 'Alle Besucher'];
    $textFields = [
        'hobbies' => ['Hobbies', 500, true],
        'favorite_series' => ['Lieblingsserie', 100, false],
        'favorite_film' => ['Lieblingsfilm', 100, false],
        'favorite_character' => ['Lieblingscharakter', 100, false],
        'favorite_music' => ['Lieblingsmusik', 100, false],
        'motto' => ['Motto', 500, true],
    ];
@endphp
<div class="flex flex-col gap-8">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Profil bearbeiten</h1>
        <p class="m-0 text-lg text-muted">
            Alles hier ist freiwillig.
            @if ($profileUrl)
                <a href="{{ $profileUrl }}" class="font-semibold underline">Dein Profil ansehen</a>
            @endif
        </p>
    </header>

    @if ($notice)
        <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="profile-message">{{ $notice }}</p>
    @endif

    <section class="flex flex-col gap-4 rounded border border-line bg-surface p-5" aria-labelledby="avatar-heading">
        <h2 id="avatar-heading" class="m-0 text-2xl">Profilbild</h2>
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
            @if ($avatarUrl !== null)
                <img src="{{ $avatarUrl }}" alt="Dein Profilbild" width="96" height="96" class="size-24 shrink-0 rounded-full object-cover" data-test="avatar">
            @else
                <span aria-hidden="true" class="inline-flex size-24 shrink-0 items-center justify-center rounded-full border border-line bg-accent-soft text-4xl font-bold text-accent" data-test="avatar-placeholder">{{ $initial }}</span>
            @endif
            <form wire:submit="saveAvatar" class="flex min-w-0 flex-col gap-3" novalidate>
                <div class="grid gap-1">
                    <label for="profile-avatar" class="font-semibold text-text2">Neues Bild</label>
                    <input id="profile-avatar" type="file" wire:model="avatar" accept="image/jpeg,image/png,image/gif,image/webp" class="max-w-full"
                        aria-describedby="profile-avatar-hint @error('avatar') profile-avatar-error @enderror" @error('avatar') aria-invalid="true" @enderror>
                    <p id="profile-avatar-hint" class="m-0 text-sm text-muted">JPG, PNG, GIF oder WebP, höchstens 2 MB und 4000 × 4000 Pixel.</p>
                    @error('avatar')
                        <p id="profile-avatar-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="avatar-submit">Bild speichern</button>
                    @if ($avatarUrl !== null)
                        <button type="button" class="button-ghost" wire:click="removeAvatar" wire:confirm="Profilbild wirklich entfernen?" data-test="avatar-remove">Bild entfernen</button>
                    @endif
                </div>
            </form>
        </div>
    </section>

    <form wire:submit="save" class="flex flex-col gap-6 rounded border border-line bg-surface p-5" novalidate>
        <h2 class="m-0 text-2xl">Über dich</h2>

        <div class="grid gap-5 sm:grid-cols-2">
            @foreach ($textFields as $field => [$label, $max, $long])
                <div @class(['grid content-start gap-1', 'sm:col-span-2' => $long])>
                    <label for="profile-{{ $field }}" class="font-semibold text-text2">{{ $label }}</label>
                    @if ($long)
                        <textarea id="profile-{{ $field }}" wire:model="{{ $field }}" rows="3" maxlength="{{ $max }}" class="field py-2"
                            aria-describedby="profile-{{ $field }}-hint @error($field) profile-{{ $field }}-error @enderror" @error($field) aria-invalid="true" @enderror></textarea>
                    @else
                        <input id="profile-{{ $field }}" type="text" wire:model="{{ $field }}" maxlength="{{ $max }}" class="field"
                            aria-describedby="profile-{{ $field }}-hint @error($field) profile-{{ $field }}-error @enderror" @error($field) aria-invalid="true" @enderror>
                    @endif
                    <p id="profile-{{ $field }}-hint" class="m-0 text-sm text-muted">Höchstens {{ $max }} Zeichen.</p>
                    @error($field)
                        <p id="profile-{{ $field }}-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </div>

        <fieldset class="m-0 grid gap-5 border-0 p-0 sm:grid-cols-2">
            <legend class="mb-3 p-0 text-xl font-semibold">Homepage</legend>
            <div class="grid content-start gap-1">
                <label for="profile-homepage_url" class="font-semibold text-text2">Adresse</label>
                <input id="profile-homepage_url" type="url" wire:model="homepage_url" maxlength="255" class="field" autocomplete="url" inputmode="url" placeholder="https://"
                    aria-describedby="profile-homepage_url-hint @error('homepage_url') profile-homepage_url-error @enderror" @error('homepage_url') aria-invalid="true" @enderror>
                <p id="profile-homepage_url-hint" class="m-0 text-sm text-muted">Beginnt mit http:// oder https://.</p>
                @error('homepage_url')
                    <p id="profile-homepage_url-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid content-start gap-1">
                <label for="profile-homepage_name" class="font-semibold text-text2">Name der Homepage</label>
                <input id="profile-homepage_name" type="text" wire:model="homepage_name" maxlength="100" class="field"
                    @error('homepage_name') aria-invalid="true" aria-describedby="profile-homepage_name-error" @enderror>
                @error('homepage_name')
                    <p id="profile-homepage_name-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </fieldset>

        <fieldset class="m-0 grid gap-5 border-0 p-0 sm:grid-cols-3">
            <legend class="mb-3 p-0 text-xl font-semibold">Geburtstag</legend>
            <div class="grid content-start gap-1">
                <label for="profile-birthday" class="font-semibold text-text2">Geburtsdatum</label>
                <input id="profile-birthday" type="date" wire:model="birthday" min="1900-01-01" max="{{ now()->subDay()->toDateString() }}" class="field"
                    @error('birthday') aria-invalid="true" aria-describedby="profile-birthday-error" @enderror>
                @error('birthday')
                    <p id="profile-birthday-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid content-start gap-1">
                <label for="profile-birthday_display" class="font-semibold text-text2">Anzeige</label>
                <select id="profile-birthday_display" wire:model="birthday_display" class="field"
                    @error('birthday_display') aria-invalid="true" aria-describedby="profile-birthday_display-error" @enderror>
                    <option value="age">Nur das Alter</option>
                    <option value="full">Ganzes Datum</option>
                </select>
                @error('birthday_display')
                    <p id="profile-birthday_display-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid content-start gap-1">
                <label for="profile-birthday_visibility" class="font-semibold text-text2">Sichtbar für</label>
                <select id="profile-birthday_visibility" wire:model="birthday_visibility" class="field"
                    @error('birthday_visibility') aria-invalid="true" aria-describedby="profile-birthday_visibility-error" @enderror>
                    @foreach ($visibilityOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('birthday_visibility')
                    <p id="profile-birthday_visibility-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </fieldset>

        <fieldset class="m-0 grid gap-5 border-0 p-0 sm:grid-cols-2">
            <legend class="mb-3 p-0 text-xl font-semibold">Wohnort</legend>
            <div class="grid content-start gap-1">
                <label for="profile-location" class="font-semibold text-text2">Ort</label>
                <input id="profile-location" type="text" wire:model="location" maxlength="100" class="field"
                    @error('location') aria-invalid="true" aria-describedby="profile-location-error" @enderror>
                @error('location')
                    <p id="profile-location-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid content-start gap-1">
                <label for="profile-location_visibility" class="font-semibold text-text2">Sichtbar für</label>
                <select id="profile-location_visibility" wire:model="location_visibility" class="field"
                    @error('location_visibility') aria-invalid="true" aria-describedby="profile-location_visibility-error" @enderror>
                    @foreach ($visibilityOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('location_visibility')
                    <p id="profile-location_visibility-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </fieldset>

        <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="profile-submit">Profil speichern</button>
    </form>
</div>
