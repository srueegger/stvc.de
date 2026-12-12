<?php

namespace Database\Factories;

use App\Import\Importers\MemberImporter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Assign a role (created on demand): admin, chefredaktion or redakteur.
     */
    public function withRole(string $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * An imported legacy account that has not been reclaimed: no email, no password.
     */
    public function legacyUnclaimed(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
            'claimed_at' => null,
            'is_legacy' => true,
            'legacy_registered_at' => now()->subYears(5),
        ])->afterCreating(function (User $user) {
            $user->assignLegacyId(MemberImporter::SOURCE, fake()->unique()->numberBetween(1, 1_000_000));
        });
    }

    /**
     * A legacy account reclaimed by its owner.
     */
    public function claimed(): static
    {
        return $this->state(fn (array $attributes) => [
            'claimed_at' => now(),
            'is_legacy' => true,
            'legacy_registered_at' => now()->subYears(5),
        ])->afterCreating(function (User $user) {
            $user->assignLegacyId(MemberImporter::SOURCE, fake()->unique()->numberBetween(1, 1_000_000));
        });
    }

    public function anonymized(): static
    {
        return $this->state(fn (array $attributes) => [
            'anonymized_at' => now(),
        ]);
    }
}
