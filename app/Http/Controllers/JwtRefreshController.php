<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\JwtTokenService;
use App\Support\JwtCookieManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class JwtRefreshController
{
    public function __construct(
        private readonly JwtTokenService $tokens,
        private readonly JwtCookieManager $cookies,
    ) {}

    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $refreshToken = $this->cookieValue($request, (string) config('auth_tokens.refresh_cookie'));

        if ($refreshToken === '') {
            return $this->unauthorized($request, 'No refresh token is available.');
        }

        $session = $request->session();
        $fingerprint = $session->get('auth_session_id');

        if (! is_string($fingerprint) || $fingerprint === '') {
            $fingerprint = Str::random(40);
            $session->put('auth_session_id', $fingerprint);
        }

        try {
            $rotated = $this->tokens->rotate($refreshToken, $fingerprint);
        } catch (Throwable) {
            $this->cookies->forget();

            return $this->unauthorized($request, 'Your session expired. Please sign in again.');
        }

        $user = User::query()->find($rotated->userId);

        if (! $user instanceof User) {
            $this->tokens->revokeFamily($rotated->family);
            $this->cookies->forget();

            return $this->unauthorized($request, 'Your session expired. Please sign in again.');
        }

        Auth::guard('web')->setUser($user);

        $session->put('auth_token_family', $rotated->family);
        $session->put('auth_started_at', $rotated->authAt);
        $session->put('last_activity_at', (int) now()->timestamp);
        $session->regenerate();

        $this->cookies->queue($rotated->accessToken, $rotated->refreshToken);

        return $request->expectsJson()
            ? response()->json(['status' => 'refreshed'])
            : redirect()->back();
    }

    private function unauthorized(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED)
            : redirect()->route('login')->withErrors(['email' => $message]);
    }

    private function cookieValue(Request $request, string $name): string
    {
        $value = $request->cookie($name, '');

        return is_string($value) ? $value : '';
    }
}
