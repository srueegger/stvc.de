<?php

use App\Models\MemberInvitation;
use App\Models\User;
use App\Notifications\LegacyInvitationNotification;
use App\Notifications\ReclaimAccountNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/**
 * 3 matching legacy accounts, plus one each: reclaimed, without email, anonymized, login 2008.
 */
function inviteFixture(): void
{
    foreach (range(1, 3) as $i) {
        User::factory()->legacyUnclaimed()->create(['email' => "alt{$i}@example.test", 'last_login_at' => '2015-06-01 12:00:00']);
    }

    User::factory()->claimed()->create(['email' => 'back@example.test', 'last_login_at' => '2015-06-01 12:00:00']);
    User::factory()->legacyUnclaimed()->create(['last_login_at' => '2015-06-01 12:00:00']);
    User::factory()->legacyUnclaimed()->anonymized()->create(['email' => 'anon@example.test', 'last_login_at' => '2015-06-01 12:00:00']);
    User::factory()->legacyUnclaimed()->create(['email' => 'old@example.test', 'last_login_at' => '2008-03-01 12:00:00']);
}

it('refuses a real send without the switch', function () {
    Notification::fake();
    inviteFixture();
    config()->set('stvc.community.invitations_enabled', false);

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010])->assertExitCode(1);

    Notification::assertNothingSent();
    expect(MemberInvitation::count())->toBe(0);
});

it('counts in a dry run without sending, even without the switch', function () {
    Notification::fake();
    inviteFixture();

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010, '--dry-run' => true])
        ->expectsOutputToContain('Offene Einladungen: 3')
        ->doesntExpectOutputToContain('@')
        ->assertExitCode(0);

    Notification::assertNothingSent();
    expect(MemberInvitation::count())->toBe(0);
});

it('includes accounts from before the login year without the filter', function () {
    inviteFixture();

    $this->artisan('stvc:invite-legacy-members', ['--dry-run' => true])
        ->expectsOutputToContain('Offene Einladungen: 4')
        ->assertExitCode(0);
});

it('is a reclaim mail, so shared handling applies', function () {
    expect(new LegacyInvitationNotification('x'))->toBeInstanceOf(ReclaimAccountNotification::class);
});

it('sends one test mail with an example nickname, a dead token and no log, even without the switch', function () {
    Notification::fake();
    inviteFixture();
    config()->set('stvc.community.invitations_enabled', false);
    DB::enableQueryLog();

    $this->artisan('stvc:invite-legacy-members', ['--test' => 'tester@example.test'])
        ->expectsOutputToContain('Test-Einladung versendet: 1')
        ->assertExitCode(0);

    Notification::assertSentOnDemandTimes(LegacyInvitationNotification::class, 1);
    Notification::assertSentOnDemand(LegacyInvitationNotification::class, function ($notification, $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        return $notifiable->routes['mail'] === 'tester@example.test'
            && str_starts_with($mail->subject, '[TEST]')
            && str_contains($html, LegacyInvitationNotification::TEST_NAME)
            && str_contains($html, LegacyInvitationNotification::TEST_TOKEN);
    });
    expect(MemberInvitation::count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});

it('rejects an invalid test address', function () {
    Notification::fake();

    $this->artisan('stvc:invite-legacy-members', ['--test' => 'kein-mail'])->assertExitCode(1);

    Notification::assertNothingSent();
});

it('invites everyone once with the switch and never twice', function () {
    Notification::fake();
    inviteFixture();
    config()->set('stvc.community.invitations_enabled', true);

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010])
        ->expectsOutputToContain('Einladungen versendet: 3')
        ->doesntExpectOutputToContain('@')
        ->assertExitCode(0);

    Notification::assertSentTimes(LegacyInvitationNotification::class, 3);
    expect(MemberInvitation::count())->toBe(3);

    $invited = User::query()->whereHas('invitation')->first();
    Notification::assertSentTo($invited, LegacyInvitationNotification::class, function ($notification) use ($invited) {
        $html = (string) $notification->toMail($invited)->render();

        return str_contains($html, urlencode($notification->token))
            && str_contains($html, '7 Tage')
            && Password::broker('reclaim')->tokenExists($invited, $notification->token);
    });

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010])
        ->expectsOutputToContain('Einladungen versendet: 0')
        ->assertExitCode(0);

    Notification::assertSentTimes(LegacyInvitationNotification::class, 3);
    expect(MemberInvitation::count())->toBe(3);
});

it('sends in batches of --limit', function () {
    Notification::fake();
    inviteFixture();
    config()->set('stvc.community.invitations_enabled', true);

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010, '--limit' => 2])
        ->expectsOutputToContain('Einladungen versendet: 2')->assertExitCode(0);
    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010, '--limit' => 2])
        ->expectsOutputToContain('Einladungen versendet: 1')->assertExitCode(0);

    Notification::assertSentTimes(LegacyInvitationNotification::class, 3);
});

it('does not mail excluded accounts', function () {
    Notification::fake();
    inviteFixture();
    config()->set('stvc.community.invitations_enabled', true);

    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 2010])->assertExitCode(0);

    $excluded = User::query()->where(fn ($q) => $q->whereNull('email')->orWhereNotNull('claimed_at')->orWhereNotNull('anonymized_at')->orWhere('last_login_at', '<', '2010-01-01'))->get();
    expect($excluded)->toHaveCount(4);
    Notification::assertNotSentTo($excluded, LegacyInvitationNotification::class);
});

it('rejects invalid options', function () {
    Notification::fake();
    config()->set('stvc.community.invitations_enabled', true);

    $this->artisan('stvc:invite-legacy-members', ['--limit' => 0])->assertExitCode(1);
    $this->artisan('stvc:invite-legacy-members', ['--since-login-year' => 'abc'])->assertExitCode(1);

    Notification::assertNothingSent();
});

it('ships the switch off by default, whatever the local env says', function () {
    $previous = [
        'getenv' => getenv('STVC_INVITATIONS_ENABLED'),
        'env' => $_ENV['STVC_INVITATIONS_ENABLED'] ?? null,
        'server' => $_SERVER['STVC_INVITATIONS_ENABLED'] ?? null,
    ];
    putenv('STVC_INVITATIONS_ENABLED');
    unset($_ENV['STVC_INVITATIONS_ENABLED'], $_SERVER['STVC_INVITATIONS_ENABLED']);

    try {
        $config = require base_path('config/stvc.php');
    } finally {
        // Restore all three sources, so later tests see the environment unchanged.
        if ($previous['getenv'] !== false) {
            putenv("STVC_INVITATIONS_ENABLED={$previous['getenv']}");
        }
        if ($previous['env'] !== null) {
            $_ENV['STVC_INVITATIONS_ENABLED'] = $previous['env'];
        }
        if ($previous['server'] !== null) {
            $_SERVER['STVC_INVITATIONS_ENABLED'] = $previous['server'];
        }
    }

    expect($config['community']['invitations_enabled'])->toBeFalse();
});

it('sends nothing for --test together with --dry-run', function () {
    Notification::fake();

    $this->artisan('stvc:invite-legacy-members', ['--test' => 'tester@example.test', '--dry-run' => true])
        ->assertExitCode(0);

    Notification::assertNothingSent();
});

it('never invites a team account merged by the import (claimed)', function () {
    Notification::fake();
    config()->set('stvc.community.invitations_enabled', true);
    $team = User::factory()->withRole('admin')->create([
        'email' => 'team@example.test',
        'is_legacy' => true,
        'claimed_at' => now(),
        'last_login_at' => '2015-06-01 12:00:00',
    ]);

    $this->artisan('stvc:invite-legacy-members')
        ->expectsOutputToContain('Einladungen versendet: 0')
        ->assertExitCode(0);

    Notification::assertNotSentTo($team, LegacyInvitationNotification::class);
    expect(MemberInvitation::count())->toBe(0);
});

it('aborts with exit 1 and rolls back log and token when queueing fails', function () {
    config()->set('stvc.community.invitations_enabled', true);
    $first = User::factory()->legacyUnclaimed()->create(['email' => 'a@example.test']);
    $second = User::factory()->legacyUnclaimed()->create(['email' => 'b@example.test']);

    $dispatcher = new class implements Dispatcher
    {
        public int $calls = 0;

        public bool $fail = true;

        public function send($notifiables, $notification): void
        {
            if ($this->fail && ++$this->calls === 2) {
                throw new RuntimeException('queue down');
            }
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void {}
    };
    app()->instance(Dispatcher::class, $dispatcher);

    $this->artisan('stvc:invite-legacy-members')
        ->expectsOutputToContain('Bis dahin versendet: 1')
        ->doesntExpectOutputToContain('@')
        ->assertExitCode(1);

    expect(MemberInvitation::pluck('user_id')->all())->toBe([$first->id])
        ->and(DB::table('password_reset_tokens')->where('email', 'b@example.test')->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', 'a@example.test')->count())->toBe(1);

    // The next run invites the account that failed.
    $dispatcher->fail = false;
    $this->artisan('stvc:invite-legacy-members')
        ->expectsOutputToContain('Einladungen versendet: 1')
        ->assertExitCode(0);

    expect(MemberInvitation::where('user_id', $second->id)->exists())->toBeTrue();
});
