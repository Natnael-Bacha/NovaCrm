<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

test('users without two factor authentication are redirected to setup', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->get(route('adminDashboard'))
        ->assertRedirect(route('two-factor.setup'));
});

test('the required two factor setup page renders a QR code and secret', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->get(route('two-factor.setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-setup')
            ->where('qrCode', fn ($value) => is_string($value) && str_contains($value, '<svg'))
            ->where('secretKey', fn ($value) => is_string($value) && $value !== '')
            ->has('recoveryCodes', 8),
        );

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('users can confirm required two factor authentication with a valid TOTP code', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)->get(route('two-factor.setup'))->assertOk();

    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->post(route('two-factor.setup.store'), [
        'code' => $code,
    ])->assertRedirect(route('dashboard'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $this->get(route('adminDashboard'))->assertOk();
});

test('an invalid TOTP code does not enable required two factor authentication', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($user)->get(route('two-factor.setup'))->assertOk();

    $this->post(route('two-factor.setup.store'), [
        'code' => '000000',
    ])->assertSessionHasErrors('code');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('confirmed two factor authentication cannot be disabled', function () {
    $user = User::factory()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertForbidden();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});
