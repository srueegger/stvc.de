<?php

namespace App\Console\Commands;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;
use Spatie\Permission\Models\Role;

class CreateTeamMember extends Command
{
    protected $signature = 'stvc:team-member {email : E-Mail-Adresse} {name : Anzeigename} {--role=redakteur : admin, chefredaktion oder redakteur}';

    protected $description = 'Legt ein Teammitglied an und verschickt einen Link zum Setzen des Passworts';

    public function handle(): int
    {
        $data = [
            'email' => $this->argument('email'),
            'name' => trim((string) $this->argument('name')),
            'role' => $this->option('role'),
        ];

        // Ruling P6: the owner reclaims the legacy account (keeps its history), then gets the role.
        $legacy = User::query()->where('name', $data['name'])->first();

        if ($legacy?->isLegacyUnclaimed()) {
            $this->error('Altkonto vorhanden: Konto zurückholen und Rolle im Backend vergeben');

            return self::FAILURE;
        }

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'name' => ['required', 'string', 'max:255', Rule::unique('users', 'name')],
            'role' => ['required', Rule::in(User::TEAM_ROLES)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make(Str::random(64));
        $user->email_verified_at = now();
        $user->save();

        $user->assignRole(Role::findOrCreate($data['role'], 'web'));

        // createToken() exists only on the concrete broker, not on the contract.
        $broker = Password::broker();

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('Der Passwort-Broker kann keine Tokens erzeugen.');
        }

        $token = $broker->createToken($user);
        $notification = new ResetPassword($token);
        $notification->url = Filament::getPanel('admin')->getResetPasswordUrl($token, $user);
        $user->notifyNow($notification);

        $this->info("Teammitglied {$user->email} ({$data['role']}) angelegt, Link zum Setzen des Passworts verschickt.");

        return self::SUCCESS;
    }
}
