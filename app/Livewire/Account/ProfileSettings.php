<?php

namespace App\Livewire\Account;

use App\Members\AvatarFiles;
use App\Members\BirthdayDisplay;
use App\Members\ProfilePresenter;
use App\Members\Visibility;
use App\Models\Profile;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Edit the own profile (plain text, shown escaped by ProfilePresenter) and avatar.
 */
class ProfileSettings extends Component
{
    use WithFileUploads;

    public const SAVED_MESSAGE = 'Dein Profil ist gespeichert.';

    public const AVATAR_SAVED_MESSAGE = 'Dein Profilbild ist gespeichert.';

    public const AVATAR_REMOVED_MESSAGE = 'Dein Profilbild ist entfernt.';

    /** Short text fields: max. 100 characters. */
    public const SHORT_FIELDS = ['favorite_series', 'favorite_film', 'favorite_character', 'favorite_music', 'homepage_name', 'location'];

    /** Long text fields: max. 500 characters. */
    public const LONG_FIELDS = ['hobbies', 'motto'];

    public const AVATAR_MAX_KB = 2048;

    /** Width and height limit: very large images would exhaust the conversion worker. */
    public const AVATAR_MAX_PIXELS = 4000;

    public string $hobbies = '';

    public string $favorite_series = '';

    public string $favorite_film = '';

    public string $favorite_character = '';

    public string $favorite_music = '';

    public string $homepage_url = '';

    public string $homepage_name = '';

    public string $motto = '';

    public string $birthday = '';

    public string $birthday_visibility = 'private';

    public string $birthday_display = 'age';

    public string $location = '';

    public string $location_visibility = 'private';

    /** @var TemporaryUploadedFile|null */
    public $avatar = null;

    public ?string $notice = null;

    public function mount(): void
    {
        $profile = $this->profile();

        foreach ([...self::SHORT_FIELDS, ...self::LONG_FIELDS, 'homepage_url'] as $field) {
            $this->{$field} = (string) $profile->getAttribute($field);
        }

        $this->birthday = $profile->birthday?->toDateString() ?? '';
        $this->birthday_visibility = $profile->birthday_visibility->value;
        $this->birthday_display = $profile->birthday_display->value;
        $this->location_visibility = $profile->location_visibility->value;
    }

    public function save(): void
    {
        $this->notice = null;

        foreach ([...self::SHORT_FIELDS, ...self::LONG_FIELDS, 'homepage_url', 'birthday'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $visibilities = array_column(Visibility::cases(), 'value');

        $this->validate([
            ...array_fill_keys(self::SHORT_FIELDS, ['nullable', 'string', 'max:100']),
            ...array_fill_keys(self::LONG_FIELDS, ['nullable', 'string', 'max:500']),
            // Only http(s) with a host; the profile page shows nothing else either.
            'homepage_url' => ['nullable', 'string', 'max:255', 'url:http,https', 'regex:#^https?://[^/?\#\s]+#i'],
            'birthday' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:today'],
            'birthday_visibility' => ['required', Rule::in($visibilities)],
            'birthday_display' => ['required', Rule::in(array_column(BirthdayDisplay::cases(), 'value'))],
            'location_visibility' => ['required', Rule::in($visibilities)],
        ], [
            '*.max' => 'Höchstens :max Zeichen.',
            'homepage_url.url' => 'Bitte gib eine Adresse mit http:// oder https:// ein.',
            'homepage_url.regex' => 'Bitte gib eine Adresse mit http:// oder https:// ein.',
            'birthday.date_format' => 'Bitte gib ein gültiges Datum ein.',
            'birthday.after_or_equal' => 'Bitte gib ein gültiges Datum ein.',
            'birthday.before' => 'Das Geburtsdatum muss in der Vergangenheit liegen.',
            '*.in' => 'Bitte wähle einen der angebotenen Werte.',
            '*.required' => 'Bitte wähle einen der angebotenen Werte.',
        ]);

        $values = [];
        foreach ([...self::SHORT_FIELDS, ...self::LONG_FIELDS, 'homepage_url', 'birthday'] as $field) {
            $values[$field] = $this->{$field} === '' ? null : $this->{$field};
        }

        $this->profile()->fill([
            ...$values,
            'birthday_visibility' => $this->birthday_visibility,
            'birthday_display' => $this->birthday_display,
            'location_visibility' => $this->location_visibility,
        ])->save();

        $this->notice = self::SAVED_MESSAGE;
    }

    public function saveAvatar(): void
    {
        $this->notice = null;

        $this->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'mimetypes:image/jpeg,image/png,image/gif,image/webp', 'max:'.self::AVATAR_MAX_KB, 'dimensions:max_width='.self::AVATAR_MAX_PIXELS.',max_height='.self::AVATAR_MAX_PIXELS],
        ], [
            'avatar.required' => 'Bitte wähle ein Bild aus.',
            'avatar.max' => 'Das Bild darf höchstens 2 MB gross sein.',
            'avatar.dimensions' => 'Das Bild darf höchstens '.self::AVATAR_MAX_PIXELS.' × '.self::AVATAR_MAX_PIXELS.' Pixel gross sein.',
            'avatar.*' => 'Erlaubt sind Bilder im Format JPG, PNG, GIF oder WebP.',
        ]);

        AvatarFiles::prepare($this->user()->addMedia($this->avatar->getRealPath()), (string) $this->avatar->guessExtension())
            ->toMediaCollection('avatar');

        $this->avatar = null;
        $this->notice = self::AVATAR_SAVED_MESSAGE;
    }

    public function removeAvatar(): void
    {
        $this->user()->clearMediaCollection('avatar');
        $this->avatar = null;
        $this->notice = self::AVATAR_REMOVED_MESSAGE;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function profile(): Profile
    {
        return $this->user()->profile()->firstOrNew();
    }

    public function render(): View
    {
        $user = $this->user();
        $user->load('media');

        return view('livewire.account.profile-settings', [
            'avatarUrl' => ProfilePresenter::avatar($user, 'profile'),
            'initial' => ProfilePresenter::initial($user->name),
            'profileUrl' => $user->profileUrl(),
        ])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Profil bearbeiten',
                description: 'Bearbeite dein Profil in der STVC-Community.',
                index: false,
            ),
        ]);
    }
}
