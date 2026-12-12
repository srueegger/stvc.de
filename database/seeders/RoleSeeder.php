<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (User::TEAM_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach (User::MEMBER_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
