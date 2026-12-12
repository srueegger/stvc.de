<?php

use App\Members\AvatarFiles;
use App\Members\ProfilePresenter;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * P13: Avatare aus der Zeit vor der Umstellung (Original öffentlich, Dateiname = Nickname)
 * werden umbenannt und auf die private Disk verschoben. Alle Werte sind erfunden.
 */
beforeEach(fn () => Storage::fake('public'));

/**
 * Avatar wie vor der Umstellung: Original auf "public", Datei- und Medienname = Nickname.
 */
function secureAvatarsLegacyMedia(User $user, string $file): void
{
    $user->addMedia(UploadedFile::fake()->image($file, 200, 200))
        ->usingName(pathinfo($file, PATHINFO_FILENAME))
        ->usingFileName($file)
        ->withCustomProperties(['legacy_path' => "community/graphics/usergraphics/{$file}", 'legacy_hash' => 'abc'])
        ->toMediaCollection('avatar', 'public');
}

it('moves old avatars to the private disk under a random name, idempotently', function () {
    $kirk = User::factory()->claimed()->create(['name' => 'Kirk']);
    $spock = User::factory()->claimed()->create(['name' => 'Spock']);
    secureAvatarsLegacyMedia($kirk, 'Kirk.jpg');
    secureAvatarsLegacyMedia($spock, 'Spock.gif');

    expect(Storage::disk('public')->exists($kirk->getFirstMedia('avatar')->getPathRelativeToRoot()))->toBeTrue();

    $this->artisan('stvc:secure-avatars')
        ->expectsOutputToContain('2 Avatare umgestellt, 0 bereits umgestellt')
        ->assertSuccessful();

    foreach ([$kirk, $spock] as $user) {
        $media = $user->fresh()->getFirstMedia('avatar');

        expect(AvatarFiles::isSecured($media))->toBeTrue()
            ->and($media->disk)->toBe(AvatarFiles::DISK)
            ->and($media->conversions_disk)->toBe('public')
            ->and($media->name)->toBe('avatar')
            ->and($media->getCustomProperty('legacy_hash'))->toBe('abc')
            ->and(Storage::disk(AvatarFiles::DISK)->exists($media->getPathRelativeToRoot()))->toBeTrue()
            ->and(ProfilePresenter::avatar($user->fresh(), 'profile'))->toContain('/conversions/');
    }

    $publicFiles = Storage::disk('public')->allFiles();
    expect($publicFiles)->not->toBeEmpty()
        ->and($publicFiles)->each->toContain('/conversions/')
        ->and(implode('|', $publicFiles))->not->toContain('Kirk')->not->toContain('Spock');

    $ids = [$kirk->fresh()->getFirstMedia('avatar')->id, $spock->fresh()->getFirstMedia('avatar')->id];

    $this->artisan('stvc:secure-avatars')
        ->expectsOutputToContain('0 Avatare umgestellt, 2 bereits umgestellt')
        ->assertSuccessful();

    expect([$kirk->fresh()->getFirstMedia('avatar')->id, $spock->fresh()->getFirstMedia('avatar')->id])->toBe($ids);
});
