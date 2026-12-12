<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/**
 * Backend profile without changing the email address. Filament would set
 * email_verified_at to null without sending a mail (email verification is off in the
 * panel), and canAccessPanel requires a confirmed address: the team account would lock
 * itself out. The website has the safe flow (confirmation first, notice to the old
 * address, ruling P11).
 */
class EditProfile extends BaseEditProfile
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/edit-profile.form.email.label'))
            ->disabled()
            ->dehydrated(false)
            ->helperText('E-Mail im Konto auf der Website ändern (/konto/einstellungen).');
    }
}
