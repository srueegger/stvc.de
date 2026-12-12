<?php

use App\Filament\Auth\EditProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

use function Pest\Livewire\livewire;

it('redirects guests from the panel to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('forbids users without a role from the panel', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});

it('grants every team role access to the panel', function (string $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get('/admin')->assertOk();
})->with(['admin', 'chefredaktion', 'redakteur']);

it('forbids team roles on an unverified account (I1)', function () {
    $this->actingAs(User::factory()->unverified()->withRole('redakteur')->create())->get('/admin')->assertForbidden();
});

it('forbids users with an unrelated role', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gast', 'web'));

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('has no public registration', function () {
    // Kein Formular: unbekannte Pfade ohne Altendung bzw. Altordner liefern 404 (Fix 5 zu Ruling P8).
    $this->get('/register')->assertNotFound();
    // /register gehoert dem Seiten-Catch-all (nur GET): POST wird mit 405 abgewiesen, nichts wird verarbeitet.
    $this->post('/register')->assertStatus(405);
    $this->get('/admin/register')->assertNotFound();
});

it('serves the password reset request page', function () {
    $this->get('/admin/password-reset/request')->assertOk();
});

it('seeds the team and member roles idempotently', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(RoleSeeder::class);

    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'chefredaktion', 'mitglied', 'moderator', 'redakteur']);
});

it('keeps roles out of mass assignment', function () {
    $user = new User;
    $user->fill(['name' => 'A', 'roles' => 'admin']);

    expect($user->getAttributes())->not->toHaveKey('roles');
});

it('creates a team member and sends a Filament reset link', function () {
    Notification::fake();

    $this->artisan('stvc:team-member', ['email' => 'test@example.test', 'name' => 'Test', '--role' => 'chefredaktion'])
        ->assertSuccessful();

    $user = User::where('email', 'test@example.test')->firstOrFail();
    expect($user->hasRole('chefredaktion'))->toBeTrue()
        ->and($user->name)->toBe('Test');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) {
        return str_contains($n->url, '/admin/password-reset/reset') && str_contains($n->url, 'signature=');
    });
});

it('defaults to the redakteur role', function () {
    Notification::fake();

    $this->artisan('stvc:team-member', ['email' => 'r@example.test', 'name' => 'R'])->assertSuccessful();

    expect(User::where('email', 'r@example.test')->first()->hasRole('redakteur'))->toBeTrue();
});

it('rejects invalid role, invalid email and duplicate email', function () {
    Notification::fake();

    $this->artisan('stvc:team-member', ['email' => 'a@example.test', 'name' => 'A', '--role' => 'king'])->assertFailed();
    $this->artisan('stvc:team-member', ['email' => 'not-an-email', 'name' => 'A'])->assertFailed();

    User::factory()->create(['email' => 'dup@example.test']);
    $this->artisan('stvc:team-member', ['email' => 'dup@example.test', 'name' => 'A'])->assertFailed();

    expect(User::count())->toBe(1);
    Notification::assertNothingSent();
});

it('keeps a team account in the panel after changing name and password in the profile (N1)', function () {
    $user = User::factory()->withRole('redakteur')->create(['name' => 'Redaktion', 'email' => 'redaktion@example.test']);
    $this->actingAs($user);

    livewire(EditProfile::class)
        ->fillForm([
            'name' => 'Redaktion Neu',
            'password' => 'neues-passwort-123',
            'passwordConfirmation' => 'neues-passwort-123',
            'currentPassword' => 'password',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user = $user->fresh();
    expect($user->name)->toBe('Redaktion Neu')
        ->and(Hash::check('neues-passwort-123', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user)->get('/admin')->assertOk();
});

it('does not change the email in the panel profile, but points to the account settings (N1)', function () {
    $user = User::factory()->withRole('admin')->create(['email' => 'admin@example.test']);
    $this->actingAs($user);

    livewire(EditProfile::class)
        ->assertFormFieldDisabled('email')
        ->assertSee('/konto/einstellungen')
        ->fillForm(['email' => 'tippfehler@example.test', 'currentPassword' => 'password'])
        ->call('save');

    $user = $user->fresh();
    expect($user->email)->toBe('admin@example.test')
        ->and($user->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user)->get('/admin')->assertOk();
    $this->get('/admin/profile')->assertOk();
});
