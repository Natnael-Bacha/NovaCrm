<?php

use App\Models\User;
use App\Notifications\PasswordChangeCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

test('all authenticated roles can open the self service password change form', function () {
    foreach (['admin', 'supervisor', 'agent', 'collector'] as $role) {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertOk()
            ->assertSee('Change Your Password')
            ->assertSee('Send Verification Code');
    }
});

test('opening password change pages does not consume the password submission limit', function () {
    Cache::flush();

    $user = User::factory()->create(['must_change_password' => false]);

    $this->actingAs($user);

    foreach (range(1, 13) as $attempt) {
        $this->get(route('password.change'))->assertOk();
    }

    $this->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'SelfService@123',
        'password_confirmation' => 'SelfService@123',
    ])->assertRedirect(route('password.change.verify'));
});

test('a verified user can change their own password after confirming the emailed code', function () {
    $user = User::factory()->create(['must_change_password' => false]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'SelfService@123',
        'password_confirmation' => 'SelfService@123',
    ])->assertRedirect(route('password.change.verify'));

    $code = null;

    Notification::assertSentTo($user, PasswordChangeCode::class, function (PasswordChangeCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    expect($code)->toMatch('/^[0-9]{6}$/')
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->post(route('password.change.confirm'), [
        'code' => $code,
    ])->assertRedirect('/');

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('SelfService@123', $user->password))->toBeTrue();
});

test('an incorrect email code does not change the password', function () {
    $user = User::factory()->create(['must_change_password' => false]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'SelfService@123',
        'password_confirmation' => 'SelfService@123',
    ])->assertRedirect(route('password.change.verify'));

    $code = null;

    Notification::assertSentTo($user, PasswordChangeCode::class, function (PasswordChangeCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    $wrongCode = $code === '000000' ? '111111' : '000000';

    $this->post(route('password.change.confirm'), [
        'code' => $wrongCode,
    ])->assertSessionHasErrors('code');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->post(route('password.change.confirm'), [
        'code' => $code,
    ])->assertRedirect('/');

    expect(Hash::check('SelfService@123', $user->fresh()->password))->toBeTrue();
});

test('the pending password change stores only a password hash', function () {
    $user = User::factory()->create(['must_change_password' => false]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'SelfService@123',
        'password_confirmation' => 'SelfService@123',
    ])->assertRedirect(route('password.change.verify'));

    $token = session()->get('password_change_token');
    $pending = Cache::get('password-change:'.$token);

    expect($pending)->toBeArray()
        ->and(json_encode($pending))->not->toContain('SelfService@123')
        ->and(Hash::check('SelfService@123', $pending['password_hash']))->toBeTrue();
});

test('a user cannot confirm a password change without a pending verification request', function () {
    $user = User::factory()->create(['must_change_password' => false]);

    $this->actingAs($user)
        ->get(route('password.change.verify'))
        ->assertRedirect(route('password.change'));

    $this->post(route('password.change.confirm'), [
        'code' => '123456',
    ])->assertRedirect(route('password.change'));

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
