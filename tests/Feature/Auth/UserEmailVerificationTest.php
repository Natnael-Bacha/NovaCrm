<?php

use App\Models\User;
use App\Notifications\PasswordChangeCode;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('an admin created user receives a verification email and cannot access the CRM until verified', function () {
    Notification::fake();

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), [
            'full_name' => 'New Team Member',
            'email' => 'new-member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'collector',
            'monthly_target' => 0,
        ])
        ->assertRedirect();

    $user = User::where('email', 'new-member@example.com')->sole();

    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->must_change_password)->toBeTrue();

    Notification::assertSentTo($user, VerifyEmail::class);

    $this->actingAs($user)
        ->get(route('collector.deals'))
        ->assertRedirect(route('verification.notice'));
});

test('a user can verify their email and then access the CRM', function () {
    $user = User::factory()->unverified()->create(['role' => 'admin']);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('home', absolute: false).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->get(route('adminDashboard'))->assertOk();
});

test('login sends an unverified user to the verification notice', function () {
    $user = User::factory()->withoutTwoFactor()->unverified()->create(['role' => 'admin']);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('verification.notice'));
});

test('an unauthenticated verification link returns to the verification URL after login', function () {
    $user = User::factory()->withoutTwoFactor()->unverified()->create(['role' => 'admin']);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->get($verificationUrl)->assertRedirect(route('login'));

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect($verificationUrl);

    $this->get($verificationUrl)
        ->assertRedirect(route('home', absolute: false).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('verification happens before a forced password change', function () {
    Notification::fake();

    $user = User::factory()->withoutTwoFactor()->unverified()->create([
        'role' => 'admin',
        'must_change_password' => true,
    ]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->get($verificationUrl)->assertRedirect(route('login'));

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect($verificationUrl);

    $this->actingAs($user)
        ->get(route('password.change'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($user)
        ->put(route('password.change.update'), [
            'current_password' => 'password',
            'password' => 'NewPassword@123',
            'password_confirmation' => 'NewPassword@123',
        ])
        ->assertRedirect(route('verification.notice'));

    expect($user->fresh()->must_change_password)->toBeTrue();

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('home', absolute: false).'?verified=1');

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('password.change'));

    $this->actingAs($user)
        ->put(route('password.change.update'), [
            'current_password' => 'password',
            'password' => 'NewPassword@123',
            'password_confirmation' => 'NewPassword@123',
        ])
        ->assertRedirect(route('password.change.verify'));

    expect($user->fresh()->must_change_password)->toBeTrue();

    $code = null;

    Notification::assertSentTo($user, PasswordChangeCode::class, function (PasswordChangeCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    $this->post(route('password.change.confirm'), [
        'code' => $code,
    ])->assertRedirect('/');

    expect($user->fresh()->must_change_password)->toBeFalse();
});

test('an admin created user must change their password after verifying email', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), [
            'full_name' => 'New Team Member',
            'email' => 'new-member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'collector',
            'monthly_target' => 0,
        ])
        ->assertRedirect();

    $user = User::where('email', 'new-member@example.com')->sole();

    expect($user->must_change_password)->toBeTrue();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('home', absolute: false).'?verified=1');

    $this->actingAs($user)
        ->get(route('collector.deals'))
        ->assertRedirect(route('password.change'));
});

test('an unverified user can resend the verification email', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create(['must_change_password' => true]);

    $this->actingAs($user)
        ->post(route('verification.send'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class);
});
