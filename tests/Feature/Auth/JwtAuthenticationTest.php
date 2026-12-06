<?php

use App\Models\AuthToken;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

function jwtCookieFromResponse(TestResponse $response, string $name): ?string
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return (string) $cookie->getValue();
        }
    }

    return null;
}

function jwtCookieObjectFromResponse(TestResponse $response, string $name): ?Cookie
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return $cookie;
        }
    }

    return null;
}

function jwtLoginUser(TestCase $test): array
{
    $user = User::factory()->withoutTwoFactor()->create([
        'email' => 'jwt-user@example.com',
        'password' => Hash::make('password'),
        'role' => 'admin',
        'email_verified_at' => now(),
        'must_change_password' => false,
    ]);

    $response = $test->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    return [$user, $response];
}

test('login issues signed JWT cookies in secure HttpOnly SameSite cookies', function () {
    config()->set('auth_tokens.cookie_secure', true);
    config()->set('auth_tokens.cookie_same_site', 'lax');

    [$user, $response] = jwtLoginUser($this);

    $response->assertRedirect(route('adminDashboard'));

    $access = jwtCookieObjectFromResponse($response, 'jwt_access');
    $refresh = jwtCookieObjectFromResponse($response, 'jwt_refresh');

    expect($access)->not->toBeNull()
        ->and($access->isHttpOnly())->toBeTrue()
        ->and($access->isSecure())->toBeTrue()
        ->and($access->getSameSite())->toBe('lax')
        ->and($refresh)->not->toBeNull()
        ->and($refresh->isHttpOnly())->toBeTrue()
        ->and($refresh->isSecure())->toBeTrue()
        ->and($refresh->getSameSite())->toBe('lax');

    expect(AuthToken::query()->where('user_id', $user->id)->count())->toBe(2);
});

test('refresh rotates access and refresh tokens and rejects reuse', function () {
    [$user, $login] = jwtLoginUser($this);

    $oldAccess = jwtCookieFromResponse($login, 'jwt_access');
    $oldRefresh = jwtCookieFromResponse($login, 'jwt_refresh');

    expect($oldAccess)->not->toBeNull()
        ->and($oldRefresh)->not->toBeNull();

    $oldAccessRecord = AuthToken::query()
        ->where('token_hash', hash('sha256', $oldAccess))
        ->firstOrFail();

    $oldRefreshRecord = AuthToken::query()
        ->where('token_hash', hash('sha256', $oldRefresh))
        ->firstOrFail();

    $family = $oldRefreshRecord->family_id;
    config()->set('auth_tokens.cookie_secure', false);

    $refreshed = $this->withUnencryptedCookie('jwt_refresh', $oldRefresh)->post(route('auth.refresh'));

    $newAccess = jwtCookieFromResponse($refreshed, 'jwt_access');
    $newRefresh = jwtCookieFromResponse($refreshed, 'jwt_refresh');

    expect($newAccess)->not->toBeNull()
        ->and($newRefresh)->not->toBeNull()
        ->and($newAccess)->not->toBe($oldAccess)
        ->and($newRefresh)->not->toBe($oldRefresh);

    expect($oldAccessRecord->fresh()->revoked_at)->not->toBeNull()
        ->and($oldRefreshRecord->fresh()->revoked_at)->not->toBeNull()
        ->and(AuthToken::query()->where('family_id', $family)->whereNull('revoked_at')->count())->toBe(2);

    $reuse = $this->withUnencryptedCookie('jwt_refresh', $oldRefresh)->post(route('auth.refresh'));

    $reuse->assertRedirect(route('login'));

    expect(AuthToken::query()->where('family_id', $family)->whereNull('revoked_at')->count())->toBe(0);
});

test('refresh tokens cannot be used from a different session', function () {
    [$user, $login] = jwtLoginUser($this);

    $refreshToken = jwtCookieFromResponse($login, 'jwt_refresh');

    expect($refreshToken)->not->toBeNull();

    $this->flushSession();

    $response = $this
        ->withUnencryptedCookie('jwt_refresh', $refreshToken)
        ->postJson(route('auth.refresh'));

    $response->assertUnauthorized();

    expect(AuthToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(2);
});

test('logout revokes the token family and forgets JWT cookies', function () {
    [$user, $login] = jwtLoginUser($this);

    $accessToken = jwtCookieFromResponse($login, 'jwt_access');
    $refreshToken = jwtCookieFromResponse($login, 'jwt_refresh');

    expect($accessToken)->not->toBeNull()
        ->and($refreshToken)->not->toBeNull();

    $response = $this
        ->withUnencryptedCookie('jwt_access', $accessToken)
        ->withUnencryptedCookie('jwt_refresh', $refreshToken)
        ->post(route('logout'));

    $response->assertRedirect('/login');
    $response->assertCookieExpired('jwt_access');
    $response->assertCookieExpired('jwt_refresh');

    expect(AuthToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(0);
});

test('idle timeout ends the authenticated session', function () {
    [$user] = jwtLoginUser($this);

    session()->put('last_activity_at', now()->subMinutes(31)->timestamp);

    $response = $this->get(route('adminDashboard'));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors('email');

    expect(AuthToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(0);
});

test('absolute session timeout ends the authenticated session', function () {
    [$user] = jwtLoginUser($this);

    session()->put('auth_started_at', now()->subMinutes(481)->timestamp);

    $response = $this->get(route('adminDashboard'));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors('email');

    expect(AuthToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(0);
});

test('revoked access tokens cannot authenticate a later request', function () {
    [$user, $login] = jwtLoginUser($this);

    $accessToken = jwtCookieFromResponse($login, 'jwt_access');

    session()->put('last_activity_at', now()->subMinutes(31)->timestamp);
    $this->get(route('adminDashboard'))->assertRedirect(route('login'));

    $response = $this->withCookie('jwt_access', $accessToken)->get(route('adminDashboard'));

    $response->assertRedirect(route('login'));
});
