<?php

use App\Models\User;
use App\Notifications\AccountRecoveryCode;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

function recoveryResetTokenFor(User $user): string
{
    $token = null;

    Notification::assertSentTo($user, AccountRecoveryCode::class, function (AccountRecoveryCode $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

function recoveryCodeFor(User $user): string
{
    $code = null;

    Notification::assertSentTo($user, AccountRecoveryCode::class, function (AccountRecoveryCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    return (string) $code;
}

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response
        ->assertOk()
        ->assertSee('signed reset link');
});

test('one recovery email contains the reset link and recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($user, AccountRecoveryCode::class, 1);
    Notification::assertNotSentTo($user, ResetPassword::class);

    $recoveryNotification = null;

    Notification::assertSentTo($user, AccountRecoveryCode::class, function (AccountRecoveryCode $notification) use (&$recoveryNotification) {
        $recoveryNotification = $notification;

        return true;
    });

    $mail = $recoveryNotification->toMail($user);

    expect($mail->actionUrl)->toBe(url(route('password.reset', [
        'token' => $recoveryNotification->token,
        'email' => $user->email,
    ], false)));
    expect(implode(' ', array_merge($mail->introLines, $mail->outroLines)))->toContain($recoveryNotification->code);

    $verification = DB::table('account_recovery_verifications')
        ->where('user_id', $user->id)
        ->first();

    expect($verification)->not->toBeNull();
    expect($verification->code_hash)->toBe(hash('sha256', $recoveryNotification->code));

    $this->assertDatabaseMissing('account_recovery_verifications', [
        'user_id' => $user->id,
        'code_hash' => $recoveryNotification->code,
    ]);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->get(route('password.reset', recoveryResetTokenFor($user)))
        ->assertOk()
        ->assertSee('One-Time Recovery Code')
        ->assertSee('name="otp"', false)
        ->assertSee('10 minutes')
        ->assertSee('Have I Been Pwned');
});

test('password can be reset with valid token and recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'otp' => recoveryCodeFor($user),
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    expect(DB::table('account_recovery_verifications')->where('user_id', $user->id)->exists())->toBeFalse();
});

test('password reset rejects passwords found in Have I Been Pwned', function () {
    Notification::fake();

    config()->set('services.hibp.enabled', true);

    Http::preventStrayRequests();

    $password = 'Tr0ub4dor&3Strong!';
    $hash = strtoupper(sha1($password));
    $prefix = substr($hash, 0, 5);
    $suffix = substr($hash, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/'.$prefix => Http::response($suffix.':7'),
    ]);

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'otp' => recoveryCodeFor($user),
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('password cannot be reset without a recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('otp');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('password cannot be reset with an invalid recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $code = recoveryCodeFor($user);
    $invalidCode = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'otp' => $invalidCode,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('otp');

    $verification = DB::table('account_recovery_verifications')
        ->where('user_id', $user->id)
        ->first();

    expect($verification->attempts)->toBe(1);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('password cannot be reset with an expired recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    DB::table('account_recovery_verifications')
        ->where('user_id', $user->id)
        ->update(['expires_at' => now()->subMinute()]);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'otp' => recoveryCodeFor($user),
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('otp');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('recovery code cannot be reused', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $token = recoveryResetTokenFor($user);
    $code = recoveryCodeFor($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'otp' => $code,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($user->fresh()),
        'email' => $user->email,
        'otp' => $code,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('otp');
});

test('password cannot be reset with another users recovery code', function () {
    Notification::fake();

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $this->post(route('password.email'), ['email' => $otherUser->email]);

    $this->post(route('password.update'), [
        'token' => recoveryResetTokenFor($user),
        'email' => $user->email,
        'otp' => recoveryCodeFor($otherUser),
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('otp');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('password cannot be reset with invalid token', function () {
    $user = User::factory()->create();

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'otp' => '123456',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertSessionHasErrors('email');
});
