<?php

namespace App\Members;

use App\Models\User;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Ruling P13: avatar originals live on a private disk under a random name (never the
 * nickname, uploads and imports alike). Only the conversions are public; they are
 * re-encoded (EXIF/GPS gone) and their names derive from the random original name,
 * so no avatar is reachable under a guessable path.
 */
final class AvatarFiles
{
    public const DISK = 'avatars_private';

    /**
     * First private location (inside the root of "local"), only read by
     * stvc:secure-avatars to move what is still there.
     */
    public const LEGACY_PRIVATE_DISK = 'avatars';

    public const LEGACY_PRIVATE_ROOT = 'app/private/avatars';

    /** Media name of every avatar (the media library defaults to the original file name). */
    public const MEDIA_NAME = 'avatar';

    /** Single conversion of GIF avatars: the unchanged file, so animations survive. */
    public const ANIMATED_CONVERSION = 'animated';

    private const FILE_NAME_PATTERN = '/^[0-9a-f]{32}\.[a-z0-9]+$/';

    public static function fileName(string $extension): string
    {
        $extension = strtolower($extension);

        return bin2hex(random_bytes(16)).($extension === '' ? '' : '.'.$extension);
    }

    /** Random file and media name on the private disk. */
    public static function prepare(FileAdder $adder, string $extension): FileAdder
    {
        return $adder->usingName(self::MEDIA_NAME)->usingFileName(self::fileName($extension));
    }

    public static function isSecured(Media $media): bool
    {
        return $media->disk === self::DISK
            && $media->name === self::MEDIA_NAME
            && preg_match(self::FILE_NAME_PATTERN, $media->file_name) === 1;
    }

    /**
     * Re-adds an avatar stored before P13 (public original, nickname as file name) under a
     * random name on the private disk. The collection keeps a single file, so the old
     * media with its public files is deleted. Custom properties (legacy hash) stay.
     */
    public static function secure(Media $media): Media
    {
        /** @var User $user */
        $user = $media->model;

        return $media->copy(
            $user,
            'avatar',
            self::DISK,
            self::fileName(pathinfo($media->file_name, PATHINFO_EXTENSION)),
            fn (FileAdder $adder) => $adder->usingName(self::MEDIA_NAME),
        );
    }
}
