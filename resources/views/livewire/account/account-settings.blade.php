<div class="flex flex-col gap-8">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Kontoeinstellungen</h1>
        <p class="m-0 text-lg text-muted">Für Änderungen an E-Mail-Adresse, Passwort, Forenbeiträgen und Konto brauchst du dein aktuelles Passwort.</p>
    </header>

    @if ($notice)
        <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="settings-message">{{ $notice }}</p>
    @endif

    <section class="flex flex-col gap-4 rounded border border-line bg-surface p-5" aria-labelledby="notifications-heading">
        <h2 id="notifications-heading" class="m-0 text-2xl">Benachrichtigungen</h2>
        <label class="flex items-start gap-2">
            <input type="checkbox" wire:model.live="forum_notifications" class="mt-0.5 size-5 shrink-0 accent-accent-bg" aria-describedby="settings-forum-notifications-hint" data-test="forum-notifications">
            <span class="font-semibold text-text2">E-Mail bei neuen Antworten in abonnierten Themen</span>
        </label>
        <p id="settings-forum-notifications-hint" class="m-0 text-sm text-muted">Pro Thema höchstens eine E-Mail, bis du es wieder besuchst. Deine Abos findest du unter <a href="{{ route('forum.subscriptions', [], false) }}" class="font-semibold">Meine Abos</a>.</p>
    </section>

    <section class="flex flex-col gap-4 rounded border border-line bg-surface p-5" aria-labelledby="email-heading">
        <h2 id="email-heading" class="m-0 text-2xl">E-Mail-Adresse ändern</h2>
        <p class="m-0 text-muted">Aktuell: <strong class="break-all text-text">{{ $user->email }}</strong>. Die neue Adresse gilt erst, wenn du den Link in der Bestätigungsmail öffnest.</p>
        <form wire:submit="changeEmail" class="flex flex-col gap-4" novalidate>
            <div class="grid gap-1">
                <label for="settings-new-email" class="font-semibold text-text2">Neue E-Mail-Adresse</label>
                <input id="settings-new-email" type="email" wire:model="new_email" class="field" autocomplete="email" autocapitalize="none" spellcheck="false" required
                    @error('new_email') aria-invalid="true" aria-describedby="settings-new-email-error" @enderror>
                @error('new_email')
                    <p id="settings-new-email-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid gap-1">
                <label for="settings-email-password" class="font-semibold text-text2">Aktuelles Passwort</label>
                <input id="settings-email-password" type="password" wire:model="email_password" class="field" autocomplete="current-password" required
                    @error('email_password') aria-invalid="true" aria-describedby="settings-email-password-error" @enderror>
                @error('email_password')
                    <p id="settings-email-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="email-submit">Bestätigungslink senden</button>
        </form>
    </section>

    <section class="flex flex-col gap-4 rounded border border-line bg-surface p-5" aria-labelledby="password-heading">
        <h2 id="password-heading" class="m-0 text-2xl">Passwort ändern</h2>
        <form wire:submit="changePassword" class="flex flex-col gap-4" novalidate>
            <div class="grid gap-1">
                <label for="settings-current-password" class="font-semibold text-text2">Aktuelles Passwort</label>
                <input id="settings-current-password" type="password" wire:model="current_password" class="field" autocomplete="current-password" required
                    @error('current_password') aria-invalid="true" aria-describedby="settings-current-password-error" @enderror>
                @error('current_password')
                    <p id="settings-current-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid gap-1">
                <label for="settings-password" class="font-semibold text-text2">Neues Passwort</label>
                <input id="settings-password" type="password" wire:model="password" class="field" autocomplete="new-password" required
                    aria-describedby="settings-password-hint @error('password') settings-password-error @enderror" @error('password') aria-invalid="true" @enderror>
                <p id="settings-password-hint" class="m-0 text-sm text-muted">Mindestens 10 Zeichen. Andere Geräte werden danach abgemeldet.</p>
                @error('password')
                    <p id="settings-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="grid gap-1">
                <label for="settings-password-confirmation" class="font-semibold text-text2">Neues Passwort wiederholen</label>
                <input id="settings-password-confirmation" type="password" wire:model="password_confirmation" class="field" autocomplete="new-password" required>
            </div>
            <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="password-submit">Passwort ändern</button>
        </form>
    </section>

    @if ($user->isVerifiedMember())
        <section class="flex flex-col gap-4 rounded border border-line bg-surface p-5" aria-labelledby="anonymize-heading">
            <h2 id="anonymize-heading" class="m-0 text-2xl">Meine Forenbeiträge anonymisieren</h2>
            <p class="m-0 text-text3">
                Alle Beiträge und Themen, die du bisher im Forum geschrieben hast, zeigen danach „Anonymes Mitglied“ statt deines Nicknames, ohne Link zu deinem Profil.
                Der Schritt lässt sich nicht rückgängig machen. Zitate in Beiträgen anderer Mitglieder bleiben unverändert.
                Neue Beiträge erscheinen wieder unter deinem Nickname.
            </p>
            <form wire:submit="anonymizeForumPosts" class="flex flex-col gap-4" novalidate>
                <div class="grid gap-1">
                    <label for="settings-anonymize-password" class="font-semibold text-text2">Passwort</label>
                    <input id="settings-anonymize-password" type="password" wire:model="anonymize_password" class="field" autocomplete="current-password" required
                        @error('anonymize_password') aria-invalid="true" aria-describedby="settings-anonymize-password-error" @enderror>
                    @error('anonymize_password')
                        <p id="settings-anonymize-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="anonymize-submit">Forenbeiträge anonymisieren</button>
            </form>
        </section>
    @endif

    <section class="flex flex-col gap-4 rounded border border-accent bg-surface p-5" aria-labelledby="delete-heading">
        <h2 id="delete-heading" class="m-0 text-2xl">Konto löschen</h2>
        <p class="m-0 text-text3">
            Dein Profil, dein Profilbild, deine E-Mail-Adresse und dein Passwort werden gelöscht. Deine Beiträge bleiben stehen und zeigen danach „Ehemaliges Mitglied“.
            Das lässt sich nicht rückgängig machen.
        </p>
        @if ($user->isTeamMember())
            <p class="m-0 rounded border border-line bg-raised p-4 font-semibold" data-test="delete-team-hint">Dein Konto gehört zum Team. Bitte wende dich an die Administration, wenn du es löschen möchtest.</p>
        @else
            <form wire:submit="deleteAccount" class="flex flex-col gap-4" novalidate>
                <div class="grid gap-1">
                    <label for="settings-delete-nickname" class="font-semibold text-text2">Zur Bestätigung deinen Nickname eintippen: <span class="break-all">{{ $user->name }}</span></label>
                    <input id="settings-delete-nickname" type="text" wire:model="delete_nickname" class="field" autocomplete="off" autocapitalize="none" spellcheck="false" required
                        @error('delete_nickname') aria-invalid="true" aria-describedby="settings-delete-nickname-error" @enderror>
                    @error('delete_nickname')
                        <p id="settings-delete-nickname-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="grid gap-1">
                    <label for="settings-delete-password" class="font-semibold text-text2">Passwort</label>
                    <input id="settings-delete-password" type="password" wire:model="delete_password" class="field" autocomplete="current-password" required
                        @error('delete_password') aria-invalid="true" aria-describedby="settings-delete-password-error" @enderror>
                    @error('delete_password')
                        <p id="settings-delete-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="delete-submit">Konto endgültig löschen</button>
            </form>
        @endif
    </section>
</div>
