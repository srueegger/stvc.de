<?php

namespace App\Models;

use App\Members\AvatarFiles;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyMemberEmail;
use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Routing\EncodedParameter;
use Illuminate\Support\Facades\Password;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasMedia, LegacyMapped, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasLegacyId, HasRoles, InteractsWithMedia, Notifiable;

    public const TEAM_ROLES = ['admin', 'chefredaktion', 'redakteur'];

    /** Community roles; every verified member has `mitglied`. */
    public const MEMBER_ROLES = ['mitglied', 'moderator'];

    /** Roles with full editorial rights (publish, review, manage master data). */
    public const EDITOR_ROLES = ['admin', 'chefredaktion'];

    public function canAccessPanel(Panel $panel): bool
    {
        // Ruling P1: team accounts are verified; a role on an unconfirmed account grants nothing.
        return $this->isTeamMember() && $this->isVerifiedMember();
    }

    /**
     * A member in every sense of the visibility levels and rights: confirmed address,
     * not anonymized, not an unreclaimed legacy account. Unconfirmed accounts may sign
     * in (P7) but count as guests everywhere else.
     */
    public function isVerifiedMember(): bool
    {
        return $this->hasVerifiedEmail() && ! $this->isAnonymized() && ! $this->isLegacyUnclaimed();
    }

    /** Forum admin: role `admin` on a verified member (sees every forum). */
    public function isForumAdmin(): bool
    {
        return $this->hasRole('admin') && $this->isVerifiedMember();
    }

    /** Global forum moderator: role `moderator` on a verified member (moderates every visible forum). */
    public function isGlobalForumModerator(): bool
    {
        return $this->hasRole('moderator') && $this->isVerifiedMember();
    }

    public function isTeamMember(): bool
    {
        return $this->hasAnyRole(self::TEAM_ROLES);
    }

    public function isEditor(): bool
    {
        return $this->hasAnyRole(self::EDITOR_ROLES);
    }

    public const ANONYMIZED_NAME = 'Ehemaliges Mitglied';

    /** @return Attribute<string, string> */
    protected function name(): Attribute
    {
        return Attribute::set(fn (string $value): string => trim($value));
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /** An imported legacy account whose owner has not reclaimed it yet. */
    public function isLegacyUnclaimed(): bool
    {
        return $this->is_legacy && $this->claimed_at === null;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function displayName(): string
    {
        return $this->isAnonymized() ? self::ANONYMIZED_NAME : $this->name;
    }

    public function profileUrl(): ?string
    {
        if ($this->isAnonymized()) {
            return null;
        }

        // Encoded here: route() would leave "/", "+" and similar characters of a nickname as they are.
        return route('members.show', ['nickname' => new EncodedParameter(rawurlencode($this->name))], false);
    }

    /** Same rule as the scope withPublicProfile, for a loaded account. */
    public function hasPublicProfile(): bool
    {
        return ! $this->isAnonymized() && ($this->is_legacy || $this->email_verified_at !== null);
    }

    /**
     * Accounts with a public profile: not anonymized, and either imported or with a
     * confirmed address (unconfirmed new registrations stay hidden).
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function withPublicProfile(Builder $query): void
    {
        $query->whereNull('anonymized_at')
            ->where(fn (Builder $q) => $q->where('is_legacy', true)->orWhereNotNull('email_verified_at'));
    }

    /**
     * The account with a public profile for a nickname, ignoring case (collation of
     * users.name, ruling P4) – or null.
     */
    public static function findByNickname(string $nickname): ?self
    {
        $nickname = trim($nickname);

        return $nickname === '' ? null : self::query()->withPublicProfile()->where('name', $nickname)->first();
    }

    /**
     * German, queued verification mail (no timing difference between known and new addresses).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyMemberEmail);
    }

    /**
     * German, queued reset mail (broker `users`). Unreclaimed legacy accounts get
     * ReclaimAccountNotification instead (RequestReset).
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Deletes open reset and reclaim links of the current address, for every broker
     * (`users`, `reclaim`): after a password change or anonymization none may work.
     */
    public function deletePasswordResetTokens(): void
    {
        if (blank($this->getEmailForPasswordReset())) {
            return;
        }

        foreach (array_keys((array) config('auth.passwords')) as $broker) {
            Password::broker((string) $broker)->deleteToken($this);
        }
    }

    /** @return HasOne<MemberInvitation, $this> */
    public function invitation(): HasOne
    {
        return $this->hasOne(MemberInvitation::class);
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** @return BelongsToMany<Award, $this> */
    public function awards(): BelongsToMany
    {
        return $this->belongsToMany(Award::class)->withPivot('position')->withTimestamps()->orderByPivot('position')->orderBy('awards.id');
    }

    /**
     * Warnings of this member (newest first). Only the member and admins see them.
     *
     * @return HasMany<MemberWarning, $this>
     */
    public function warnings(): HasMany
    {
        return $this->hasMany(MemberWarning::class)->latest('issued_at')->latest('id');
    }

    /**
     * Point bookings of this member, newest first.
     *
     * @return HasMany<PointTransaction, $this>
     */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class)->latest('created_at')->latest('id');
    }

    /** Number of confirmed friendships (level 1 or higher), whichever side this member is on. */
    public function confirmedFriendsCount(): int
    {
        return Friendship::query()->involving($this)->where('level', '>=', 1)->count();
    }

    /** Friendship requests waiting for this member's answer (first requests and deepenings). */
    public function pendingFriendRequestsCount(): int
    {
        return Friendship::query()->involving($this)->whereNotNull('pending_by_id')->where('pending_by_id', '!=', $this->id)->count();
    }

    /** @return HasMany<MemberRating, $this> */
    public function ratingsReceived(): HasMany
    {
        return $this->hasMany(MemberRating::class, 'rated_id');
    }

    /**
     * Average of all ratings of this member, null without ratings. Uses the value of withAvg/loadAvg
     * ("ratings_received_avg_score") when the request has loaded it, else asks once.
     */
    public function ratingAverage(): ?float
    {
        $average = array_key_exists('ratings_received_avg_score', $this->attributes)
            ? $this->attributes['ratings_received_avg_score']
            : $this->ratingsReceived()->avg('score');

        return $average === null ? null : (float) $average;
    }

    /** Number of ratings of this member; uses withCount/loadCount ("ratings_received_count") when loaded. */
    public function ratingsCount(): int
    {
        return (int) (array_key_exists('ratings_received_count', $this->attributes)
            ? $this->attributes['ratings_received_count']
            : $this->ratingsReceived()->count());
    }

    public function registerMediaCollections(): void
    {
        // Ruling P13: original private, only the conversions on the public media disk.
        $this->addMediaCollection('avatar')
            ->singleFile()
            ->useDisk(AvatarFiles::DISK)
            ->storeConversionsOnDisk((string) config('media-library.disk_name'))
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Animated GIF avatars: one unchanged copy (GIF has no EXIF block), shown for
        // every size. Exactly one conversion: without manipulations the media library
        // moves its temporary copy instead of copying it.
        if ($media?->mime_type === 'image/gif') {
            $this->addMediaConversion(AvatarFiles::ANIMATED_CONVERSION)
                ->performOnCollections('avatar')
                ->withoutManipulations()
                ->keepOriginalImageFormat();

            return;
        }

        // Re-encoded to WebP: EXIF and GPS data of the original do not survive.
        foreach (['thumb' => 96, 'profile' => 256] as $name => $size) {
            $this->addMediaConversion($name)
                ->performOnCollections('avatar')
                ->fit(Fit::Crop, $size, $size)
                ->format('webp');
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'claimed_at' => 'datetime',
            'legacy_registered_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'pending_roles' => 'array',
            'is_legacy' => 'boolean',
            'points' => 'integer',
            'activity_rate' => 'float',
            'character_points' => 'integer',
            'last_visit_bonus_on' => 'date',
            'forum_notifications' => 'boolean',
            'forum_marked_read_at' => 'datetime',
            'forum_legacy_subscriptions_imported_at' => 'datetime',
            'forum_posts_anonymized_at' => 'datetime',
        ];
    }
}
