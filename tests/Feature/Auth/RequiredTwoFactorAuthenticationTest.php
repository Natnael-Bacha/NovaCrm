<?php

use App\Models\User;
use App\Notifications\TwoFactorAuthenticationChanged;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

test('users without two factor authentication are redirected to setup', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->get(route('adminDashboard'))
        ->assertRedirect(route('two-factor.setup'));
});

test('users who must change their password can reach password change before two factor setup', function () {
    $user = User::factory()->withoutTwoFactor()->create([
        'role' => 'admin',
        'must_change_password' => true,
    ]);

    $this->actingAs($user)
        ->get(route('password.change'))
        ->assertOk()
        ->assertSee('Change Your Password');
});

test('the required two factor setup page renders a QR code and secret', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->get(route('two-factor.setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-password'),
        );

    $this->post(route('two-factor.setup.confirm-password'), [
        'current_password' => 'password',
    ])->assertRedirect(route('two-factor.setup'));

    $this->get(route('two-factor.setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-setup')
            ->where('qrCode', fn ($value) => is_string($value) && str_contains($value, '<svg'))
            ->where('secretKey', fn ($value) => is_string($value) && $value !== '')
            ->has('recoveryCodes', 8),
        );

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('password confirmation forces Inertia to reload the two factor setup page', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->withHeader('X-Inertia', 'true')
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'password',
        ])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('two-factor.setup'))
        ->assertSessionHas('two_factor.setup_password_confirmed_until');
});

test('users can confirm required two factor authentication with a valid TOTP code', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    Notification::fake();

    $this->actingAs($user)
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'password',
        ])
        ->assertRedirect(route('two-factor.setup'));

    $this->get(route('two-factor.setup'))->assertOk();
    Notification::assertNothingSent();

    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->post(route('two-factor.setup.store'), [
        'code' => $code,
    ])->assertRedirect(route('dashboard'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    Notification::assertSentTo(
        $user,
        TwoFactorAuthenticationChanged::class,
        fn (TwoFactorAuthenticationChanged $notification) => $notification->enabled,
    );

    $this->get(route('adminDashboard'))->assertOk();
});

test('recovery codes generated during setup can be used to sign in', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'password',
        ])
        ->assertRedirect(route('two-factor.setup'));

    $this->get(route('two-factor.setup'))->assertOk();

    $recoveryCode = $user->fresh()->recoveryCodes()[0];
    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->post(route('two-factor.setup.store'), [
        'code' => $code,
    ])->assertRedirect(route('dashboard'));

    $this->post(route('logout'));

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login'), [
        'recovery_code' => $recoveryCode,
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain($recoveryCode);
});

test('an invalid TOTP code does not enable required two factor authentication', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'password',
        ])
        ->assertRedirect(route('two-factor.setup'));

    $this->get(route('two-factor.setup'))->assertOk();

    $this->post(route('two-factor.setup.store'), [
        'code' => '000000',
    ])->assertSessionHasErrors('code');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('two factor setup requires the correct current password before revealing its QR code', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'incorrect',
        ])
        ->assertSessionHasErrors('current_password');

    $this->get(route('two-factor.setup'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-password'),
        );
});

test('two factor confirmation is rate limited', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->post(route('two-factor.setup.confirm-password'), [
            'current_password' => 'password',
        ])
        ->assertRedirect(route('two-factor.setup'));

    $this->get(route('two-factor.setup'))->assertOk();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.setup.store'), [
            'code' => 'invalid',
        ])->assertSessionHasErrors('code');
    }

    $this->post(route('two-factor.setup.store'), [
        'code' => 'invalid',
    ])->assertTooManyRequests();
});

test('users are emailed when two factor authentication is disabled', function () {
    $user = User::factory()->withTwoFactor()->create([
        'two_factor_confirmed_at' => null,
    ]);

    Notification::fake();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'));

    expect($user->fresh()->two_factor_secret)->toBeNull();
    Notification::assertSentTo(
        $user,
        TwoFactorAuthenticationChanged::class,
        fn (TwoFactorAuthenticationChanged $notification) => ! $notification->enabled,
    );
});

test('confirmed two factor authentication cannot be disabled', function () {
    $user = User::factory()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertForbidden();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});
