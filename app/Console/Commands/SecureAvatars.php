<?php

namespace App\Console\Commands;

use App\Members\AvatarFiles;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Ruling P13: moves avatars stored before the change (public original, nickname as file
 * name) to the private disk under a random name and builds their public conversions.
 * Also moves originals from the first private location to their own disk (N2).
 * Idempotent: avatars already moved are left alone.
 */
class SecureAvatars extends Command
{
    protected $signature = 'stvc:secure-avatars';

    protected $description = 'Stellt bestehende Avatare um: zufälliger Dateiname, Original auf der privaten Disk';

    public function handle(): int
    {
        // Conversions right away: the old public files are gone once the new media exists.
        config(['media-library.queue_conversions_by_default' => false]);

        // Read-only access to the first private location, which has no disk entry anymore.
        if (config('filesystems.disks.'.AvatarFiles::LEGACY_PRIVATE_DISK) === null) {
            config(['filesystems.disks.'.AvatarFiles::LEGACY_PRIVATE_DISK => [
                'driver' => 'local',
                'root' => storage_path(AvatarFiles::LEGACY_PRIVATE_ROOT),
                'throw' => false,
            ]]);
        }

        $moved = 0;
        $secured = 0;
        $failed = 0;

        // Ids up front: moving creates new media rows, which must not be visited again.
        $ids = Media::query()
            ->where('model_type', (new User)->getMorphClass())
            ->where('collection_name', 'avatar')
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $media = Media::query()->with('model')->find($id);

            if ($media === null) {
                continue;
            }

            if (AvatarFiles::isSecured($media)) {
                $secured++;

                continue;
            }

            try {
                AvatarFiles::secure($media);
                $moved++;
            } catch (Throwable $e) {
                // Only the media id: file names and paths contain nicknames.
                $this->warn("Avatar {$id} nicht umgestellt (".class_basename($e).')');
                $failed++;
            }
        }

        $this->info("{$moved} Avatare umgestellt, {$secured} bereits umgestellt, {$failed} fehlgeschlagen.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
