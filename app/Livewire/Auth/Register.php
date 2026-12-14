<?php

namespace App\Livewire\Auth;

use App\Members\AnonymizeMember;
use App\Members\InvisibleCharacters;
use App\Models\User;
use App\Notifications\RegistrationAttemptForExistingEmail;
use App\View\PageMeta;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Normalizer;
use Spatie\Permission\Models\Role;

/**
 * Member registration. Spam protection without third parties: honeypot, minimum
 * fill-in time (encrypted timestamp) and a rate limit per IP; the IP is never stored.
 * A known email address gets the same answer as a new one (no enumeration).
 */
class Register extends Component
{
    public const SUCCESS_MESSAGE = 'Wir haben dir eine E-Mail geschickt. Bitte bestätige deine Adresse über den Link darin. Hast du schon ein Konto bei uns, findest du in der Mail den Weg dorthin.';

    public const NAME_RESERVED = 'Dieser Nickname ist nicht verfügbar. Bitte wähle einen anderen.';

    /** Nicknames that would shadow a fixed address below /mitglieder. */
    public const RESERVED_NAMES = ['rangliste'];

    public const NAME_TAKEN = 'Dieser Nickname ist vergeben. Ist es dein altes Konto?';

    public const MIN_SECONDS = 3;

    public const MAX_PER_HOUR = 3;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** Honeypot: invisible for people, bots fill it. */
    public string $website = '';

    /** Form tokens older than this are rejected (no reuse of an old token). */
    public const MAX_FORM_AGE_SECONDS = 7200;

    private const TOKEN_PREFIX = 'reg:';

    /** Encrypted (and thereby signed) time the form was shown; locked against client updates. */
    #[Locked]
    public string $startedAt = '';

    public function mount(): void
    {
        $this->startedAt = Crypt::encryptString(self::TOKEN_PREFIX.now()->getTimestamp());
    }

    public function register(): void
    {
        $key = 'member-register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'form' => "Zu viele Registrierungen von deinem Anschluss. Bitte versuche es in {$minutes} Minuten erneut.",
            ]);
        }

        if ($this->website !== '') {
            RateLimiter::hit($key, 3600);
            $this->succeed();

            return;
        }

        if (! $this->filledLongEnough()) {
            // Fresh token: a second submit after the minimum time works, also for a form left open too long.
            $this->mount();

            throw ValidationException::withMessages([
                'form' => 'Das ging uns zu schnell oder das Formular war zu lange offen. Bitte prüfe deine Angaben und sende es in ein paar Sekunden noch einmal ab.',
            ]);
        }

        $this->name = self::normalizeName($this->name);
        $this->email = Str::lower(trim($this->email));

        $this->validate($this->rules(), $this->messages());

        RateLimiter::hit($key, 3600);

        // Hash in every branch: the answer time must not reveal a known address.
        $password = Hash::make($this->password);
        $existing = User::query()->where('email', $this->email)->first();

        if ($existing !== null) {
            if (! $existing->isAnonymized()) {
                $existing->notify(new RegistrationAttemptForExistingEmail);
            }

            $this->succeed();

            return;
        }

        $user = DB::transaction(function () use ($password): User {
            $user = new User;
            $user->name = $this->name;
            $user->email = $this->email;
            $user->password = $password;
            $user->claimed_at = now();
            $user->save();

            $user->assignRole(Role::findOrCreate('mitglied', 'web'));
            $user->profile()->create();

            return $user;
        });

        // Ruling P7: no login here, so a known and a new address leave the same session state.
        event(new Registered($user));

        $this->succeed();
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[\pL\pN ._-]+$/u', 'regex:/\pL/u', 'not_regex:'.InvisibleCharacters::PATTERN, 'not_regex:'.AnonymizeMember::NAME_PATTERN, fn (string $attribute, mixed $value, \Closure $fail) => in_array(mb_strtolower(trim((string) $value)), self::RESERVED_NAMES, true) ? $fail(self::NAME_RESERVED) : null, Rule::unique('users', 'name')],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:10', 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.required' => 'Bitte wähle einen Nickname.',
            'name.min' => 'Der Nickname muss 3 bis 30 Zeichen lang sein.',
            'name.max' => 'Der Nickname muss 3 bis 30 Zeichen lang sein.',
            'name.regex' => 'Erlaubt sind Buchstaben, Ziffern, Leerzeichen sowie - _ und . – mit mindestens einem Buchstaben.',
            'name.not_regex' => 'Erlaubt sind Buchstaben, Ziffern, Leerzeichen sowie - _ und . – mit mindestens einem Buchstaben.',
            'name.unique' => self::NAME_TAKEN,
            'email.required' => 'Bitte gib deine E-Mail-Adresse ein.',
            'email.email' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
            'email.max' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
            'password.required' => 'Bitte wähle ein Passwort.',
            'password.min' => 'Das Passwort muss mindestens 10 Zeichen lang sein.',
            'password.max' => 'Das Passwort darf höchstens 255 Zeichen lang sein.',
            'password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.',
        ];
    }

    private function filledLongEnough(): bool
    {
        try {
            $token = Crypt::decryptString($this->startedAt);
        } catch (DecryptException) {
            return false;
        }

        // Only our own token counts, not any other value the app encrypts (e.g. cookies).
        if (! str_starts_with($token, self::TOKEN_PREFIX) || ! ctype_digit($digits = substr($token, strlen(self::TOKEN_PREFIX)))) {
            return false;
        }

        $age = now()->getTimestamp() - (int) $digits;

        return $age >= self::MIN_SECONDS && $age <= self::MAX_FORM_AGE_SECONDS;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        return class_exists(Normalizer::class) ? (string) Normalizer::normalize($name, Normalizer::FORM_C) : $name;
    }

    /**
     * Identical answer for a new account, a known address and a filled honeypot.
     */
    private function succeed(): void
    {
        session()->flash('status', self::SUCCESS_MESSAGE);

        $this->redirect(route('verification.notice', absolute: false));
    }

    public function render(): View
    {
        return view('livewire.auth.register')->layout('components.layouts.site', [
            'meta' => new PageMeta(
                title: 'Registrieren',
                description: 'Werde Mitglied in der STVC-Community.',
                index: false,
            ),
        ]);
    }
}
