<?php

use App\Models\User;
use App\Notifications\AccountLocked;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
    Cache::flush();
});

function clearLoginRateLimit(User $user): void
{
    $throttleKey = Str::transliterate(Str::lower($user->email).'|127.0.0.1');

    RateLimiter::clear(md5('login'.$throttleKey));
}

test('an account locks after five failed login attempts', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    $fail = fn () => $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $fail();
    }

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'Your account is now locked. Check your email for the unlock link or try again in 15 minutes.',
    ]);

    Notification::assertSentToTimes($user, AccountLocked::class, 1);

    clearLoginRateLimit($user);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('the emailed unlock link verifies email ownership and unlocks the account', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $unlockUrl = null;

    Notification::assertSentTo($user, AccountLocked::class, function (AccountLocked $notification) use (&$unlockUrl) {
        $unlockUrl = $notification->url;

        return true;
    });

    expect($unlockUrl)->toContain(route('account.unlock', ['user' => $user->id], false));
    expect($unlockUrl)->not->toContain('password=');
    expect($unlockUrl)->not->toContain('token=');

    $this->get($unlockUrl)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Your account has been unlocked. You can now sign in.');

    $this->get($unlockUrl)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    clearLoginRateLimit($user);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('adminDashboard'));
});

test('a tampered unlock link is rejected', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $unlockUrl = null;

    Notification::assertSentTo($user, AccountLocked::class, function (AccountLocked $notification) use (&$unlockUrl) {
        $unlockUrl = $notification->url;

        return true;
    });

    $tamperedUrl = str_replace('signature=', 'signature=tampered', (string) $unlockUrl);

    $this->get($tamperedUrl)->assertForbidden();

    clearLoginRateLimit($user);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');
});

test('an expired lockout allows login again', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    Cache::put('account-lock:'.$user->id, now()->timestamp - 1, now()->addMinutes(15));

    clearLoginRateLimit($user);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('adminDashboard'));
});

test('a successful login clears failed attempts', function () {
    $user = User::factory()->withoutTwoFactor()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('adminDashboard'));

    $this->post(route('logout'))->assertRedirect('/login');

    clearLoginRateLimit($user);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('adminDashboard'));
});
