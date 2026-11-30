<?php

use App\Models\User;
use App\Notifications\PasswordChangeCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

test('users who must change their password are redirected to the change password page', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)
        ->get('/admin/dashboard')
        ->assertRedirect(route('password.change'));
});

test('users can change a forced password after confirming the emailed code', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'NewPassword@123',
        'password_confirmation' => 'NewPassword@123',
    ])->assertRedirect(route('password.change.verify'));

    $code = null;

    Notification::assertSentTo($user, PasswordChangeCode::class, function (PasswordChangeCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    expect($user->fresh()->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->post(route('password.change.confirm'), [
        'code' => $code,
    ])->assertRedirect('/');

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('NewPassword@123', $user->password))->toBeTrue();
});

test('unverified users cannot change a forced password before verifying email', function () {
    $user = User::factory()->unverified()->create(['must_change_password' => true]);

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

    $user->refresh();

    expect($user->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('weak new passwords are rejected', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'weakpassword',
        'password_confirmation' => 'weakpassword',
    ])->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

test('the password change form explains how to create a strong password', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)
        ->get(route('password.change'))
        ->assertOk()
        ->assertSee('Have I Been Pwned')
        ->assertSee('at least 12 characters')
        ->assertSee('one-time code sent to your email');
});

test('passwords found in Have I Been Pwned are rejected', function () {
    config()->set('services.hibp.enabled', true);

    Http::preventStrayRequests();

    $password = 'Qwerty@12345';
    $hash = strtoupper(sha1($password));
    $prefix = substr($hash, 0, 5);
    $suffix = substr($hash, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/'.$prefix => Http::response($suffix.':212609'),
    ]);

    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors([
        'password' => 'This password has appeared in a data leak. Please choose a different password.',
    ]);

    expect($user->fresh()->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('passwords absent from Have I Been Pwned are accepted after email verification', function () {
    config()->set('services.hibp.enabled', true);

    Http::preventStrayRequests();

    $password = 'Tr0ub4dor&3Strong!';
    $hash = strtoupper(sha1($password));
    $prefix = substr($hash, 0, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/'.$prefix => Http::response(str_repeat('A', 35).':1'),
    ]);

    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertRedirect(route('password.change.verify'));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'https://api.pwnedpasswords.com/range/'.$prefix));

    $code = null;

    Notification::assertSentTo($user, PasswordChangeCode::class, function (PasswordChangeCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    expect($user->fresh()->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->post(route('password.change.confirm'), [
        'code' => $code,
    ])->assertRedirect('/');

    expect($user->fresh()->must_change_password)->toBeFalse()
        ->and(Hash::check($password, $user->fresh()->password))->toBeTrue();
});
