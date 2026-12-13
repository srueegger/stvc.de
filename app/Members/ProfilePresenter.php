<?php

namespace App\Members;

use App\Models\Profile;
use App\Models\User;
use App\Points\Ranks;
use Carbon\CarbonInterface;

/**
 * The data of a profile page, reduced to what the viewer may see. The view gets
 * only this array, never the model, so private fields cannot leak by accident.
 */
final class ProfilePresenter
{
    /** Free-text fields in display order: key => label. */
    public const TEXT_FIELDS = [
        'hobbies' => 'Hobbies',
        'favorite_series' => 'Lieblingsserie',
        'favorite_film' => 'Lieblingsfilm',
        'favorite_character' => 'Lieblingscharakter',
        'favorite_music' => 'Lieblingsmusik',
    ];

    /**
     * @return array{
     *     name: string,
     *     url: string,
     *     initial: string,
     *     avatar: string|null,
     *     rank: string,
     *     points: int|null,
     *     character_points: int|null,
     *     member_since: string,
     *     last_seen: string|null,
     *     unclaimed: bool,
     *     fields: list<array{label: string, value: string}>,
     *     homepage: array{url: string, label: string}|null,
     *     motto: string|null,
     *     birthday: array{label: string, value: string}|null,
     *     location: string|null,
     *     awards: list<array{name: string, image: string}>,
     * }
     */
    public static function for(User $owner, ?User $viewer): array
    {
        $unclaimed = $owner->isLegacyUnclaimed();

        $data = [
            'name' => $owner->name,
            'url' => (string) $owner->profileUrl(),
            'initial' => self::initial($owner->name),
            'avatar' => null,
            'rank' => self::rank($owner),
            'points' => null,
            'character_points' => null,
            'member_since' => self::memberSince($owner)->translatedFormat('j. F Y'),
            'last_seen' => null,
            'unclaimed' => $unclaimed,
            'fields' => [],
            'homepage' => null,
            'motto' => null,
            'birthday' => null,
            'location' => null,
            'awards' => [],
        ];

        // Unreclaimed legacy accounts show only nickname, rank and "member since".
        if ($unclaimed) {
            return $data;
        }

        $data['points'] = (int) $owner->points;
        $data['character_points'] = (int) $owner->character_points;
        $data['avatar'] = self::avatar($owner, 'profile');
        $data['last_seen'] = $owner->last_seen_at?->translatedFormat('F Y');
        $data['awards'] = self::awards($owner);

        $profile = $owner->profile;
        if ($profile === null) {
            return $data;
        }

        foreach (self::TEXT_FIELDS as $key => $label) {
            $value = trim((string) $profile->getAttribute($key));
            if ($value !== '') {
                $data['fields'][] = ['label' => $label, 'value' => $value];
            }
        }

        $data['homepage'] = self::homepage($profile);
        $data['motto'] = filled($profile->motto) ? trim($profile->motto) : null;
        $data['birthday'] = self::birthday($profile, $owner, $viewer);
        $data['location'] = filled($profile->location) && $profile->location_visibility->isVisibleTo($viewer, $owner)
            ? trim($profile->location)
            : null;

        return $data;
    }

    /** Current rank; unclaimed legacy accounts keep the imported one (E6), else "Kadett". */
    public static function rank(User $user): string
    {
        if ($user->isLegacyUnclaimed()) {
            return filled($user->legacy_rank) ? $user->legacy_rank : (filled($user->rank) ? $user->rank : Ranks::for(0, null));
        }

        return filled($user->rank) ? $user->rank : Ranks::for(0, null);
    }

    public static function initial(string $name): string
    {
        return mb_strtoupper(mb_substr($name, 0, 1));
    }

    /**
     * Public avatar URL of a conversion (animated GIFs: their single unchanged copy), or
     * null. Never the original, it is private (P13). Uses the loaded media relation, so
     * lists can eager load it.
     */
    public static function avatar(User $user, string $conversion): ?string
    {
        if ($user->isLegacyUnclaimed()) {
            return null;
        }

        $media = $user->getFirstMedia('avatar');

        if ($media === null) {
            return null;
        }

        $name = $media->mime_type === 'image/gif' ? AvatarFiles::ANIMATED_CONVERSION : $conversion;

        return $media->hasGeneratedConversion($name) ? $media->getUrl($name) : null;
    }

    /** @return list<array{name: string, image: string}> awards with a graphic, in the member's order */
    private static function awards(User $owner): array
    {
        $awards = [];

        foreach ($owner->awards()->with('media')->get() as $award) {
            $image = $award->getFirstMediaUrl('image');

            if ($image !== '') {
                $awards[] = ['name' => $award->name, 'image' => $image];
            }
        }

        return $awards;
    }

    private static function memberSince(User $user): CarbonInterface
    {
        return $user->legacy_registered_at ?? $user->created_at ?? now();
    }

    /** @return array{url: string, label: string}|null */
    private static function homepage(Profile $profile): ?array
    {
        $url = trim((string) $profile->homepage_url);
        $scheme = mb_strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '') {
            return null;
        }

        $label = trim((string) $profile->homepage_name);

        return ['url' => $url, 'label' => $label !== '' ? $label : $host];
    }

    /** @return array{label: string, value: string}|null */
    private static function birthday(Profile $profile, User $owner, ?User $viewer): ?array
    {
        if ($profile->birthday === null || ! $profile->birthday_visibility->isVisibleTo($viewer, $owner)) {
            return null;
        }

        return $profile->birthday_display === BirthdayDisplay::Full
            ? ['label' => 'Geburtstag', 'value' => $profile->birthday->translatedFormat('j. F Y')]
            : ['label' => 'Alter', 'value' => $profile->birthday->age.' Jahre'];
    }
}
