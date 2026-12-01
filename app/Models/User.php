<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const TEAM_ROLES = ['admin', 'chefredaktion', 'redakteur'];

    /** Roles with full editorial rights (publish, review, manage master data). */
    public const EDITOR_ROLES = ['admin', 'chefredaktion'];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isTeamMember();
    }

    public function isTeamMember(): bool
    {
        return $this->hasAnyRole(self::TEAM_ROLES);
    }

    public function isEditor(): bool
    {
        return $this->hasAnyRole(self::EDITOR_ROLES);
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
        ];
    }
}
