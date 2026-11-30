<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ThrottlePasswordResetRequests
{
    private const LIMIT = 3;

    private const DECAY_SECONDS = 86400;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('password.email', 'password.update')) {
            return $next($request);
        }

        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::LIMIT)) {
            throw new ThrottleRequestsException(
                'Too many password reset attempts. Please try again later.',
                null,
                ['Retry-After' => max(1, RateLimiter::availableIn($key))],
            );
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return $next($request);
    }

    private function throttleKey(Request $request): string
    {
        $identifier = (string) $request->input('email', '');

        if ($identifier === '') {
            $identifier = (string) $request->route('token', '');
        }

        return 'password-reset:'.hash('sha256', Str::transliterate(Str::lower($identifier)).'|'.$request->ip());
    }
}
