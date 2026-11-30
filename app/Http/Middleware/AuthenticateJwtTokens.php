<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtTokenService;
use App\Support\JwtCookieManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class AuthenticateJwtTokens
{
    public function __construct(
        private readonly JwtTokenService $tokens,
        private readonly JwtCookieManager $cookies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('auth.refresh') || ! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $session = $request->session();
        $now = (int) now()->timestamp;

        $sessionFingerprint = $session->get('auth_session_id');

        if (! is_string($sessionFingerprint) || $sessionFingerprint === '') {
            return $this->establishTokens($request, $next, $user, $now);
        }

        $lastActivity = (int) $session->get('last_activity_at', $now);

        if ($lastActivity <= 0) {
            $lastActivity = $now;
            $session->put('last_activity_at', $lastActivity);
        }

        if ($now - $lastActivity > ((int) config('auth_tokens.idle_timeout') * 60)) {
            return $this->endSession($request, 'Your session expired due to inactivity. Please sign in again.');
        }

        $authAt = (int) $session->get('auth_started_at', $now);

        if ($authAt <= 0) {
            $authAt = $now;
            $session->put('auth_started_at', $authAt);
        }

        if ($now - $authAt > ((int) config('auth_tokens.absolute_timeout') * 60)) {
            return $this->endSession($request, 'Your session expired. Please sign in again.');
        }

        $accessToken = $this->cookieValue($request, (string) config('auth_tokens.access_cookie'));
        $claims = null;

        if ($accessToken !== '') {
            try {
                $claims = $this->tokens->claimsForActiveAccessToken($accessToken, $sessionFingerprint);
            } catch (Throwable) {
                $claims = null;
            }
        }

        if ($claims === null) {
            $refreshToken = $this->cookieValue($request, (string) config('auth_tokens.refresh_cookie'));

            if ($accessToken === '' && $refreshToken === '') {
                $existingFamily = $session->get('auth_token_family');

                if (is_string($existingFamily) && $existingFamily !== '') {
                    $this->tokens->revokeFamily($existingFamily);
                }

                $pair = $this->tokens->issuePair($user, $sessionFingerprint, $authAt);

                $session->put('auth_token_family', $pair->family);

                $response = $next($request);
                $this->cookies->queue($pair->accessToken, $pair->refreshToken);

                return $response;
            }

            if ($refreshToken === '') {
                return $this->endSession($request, 'Your session expired. Please sign in again.');
            }

            try {
                $rotated = $this->tokens->rotate($refreshToken, $sessionFingerprint);
            } catch (Throwable) {
                return $this->endSession($request, 'Your session expired. Please sign in again.');
            }

            $session->regenerate();
            $session->put('auth_token_family', $rotated->family);
            $session->put('auth_started_at', $rotated->authAt);
            $session->put('last_activity_at', (int) now()->timestamp);

            $response = $next($request);
            $this->cookies->queue($rotated->accessToken, $rotated->refreshToken);

            return $response;
        }

        $session->put('last_activity_at', $now);

        return $next($request);
    }

    private function establishTokens(Request $request, Closure $next, User $user, int $now): Response
    {
        $session = $request->session();
        $fingerprint = Str::random(40);

        $session->put('auth_session_id', $fingerprint);
        $session->put('auth_started_at', $now);
        $session->put('last_activity_at', $now);

        $pair = $this->tokens->issuePair($user, $fingerprint, $now);

        $session->put('auth_token_family', $pair->family);

        $response = $next($request);
        $this->cookies->queue($pair->accessToken, $pair->refreshToken);

        return $response;
    }

    private function endSession(Request $request, string $message): Response
    {
        $family = $request->session()->get('auth_token_family');

        if (is_string($family) && $family !== '') {
            $this->tokens->revokeFamily($family);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->cookies->forget();

        return $request->expectsJson()
            ? response()->json(['message' => $message], 401)
            : redirect()->route('login')->withErrors(['email' => $message]);
    }

    private function cookieValue(Request $request, string $name): string
    {
        $value = $request->cookie($name, '');

        return is_string($value) ? $value : '';
    }
}
