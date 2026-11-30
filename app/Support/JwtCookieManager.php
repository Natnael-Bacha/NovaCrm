<?php

namespace App\Support;

use Illuminate\Support\Facades\Cookie;

final class JwtCookieManager
{
    public function queue(string $accessToken, string $refreshToken): void
    {
        $this->queueCookie(
            (string) config('auth_tokens.access_cookie'),
            $accessToken,
            (int) config('auth_tokens.access_ttl'),
        );

        $this->queueCookie(
            (string) config('auth_tokens.refresh_cookie'),
            $refreshToken,
            (int) config('auth_tokens.refresh_ttl'),
        );
    }

    public function forget(): void
    {
        $this->queueCookie((string) config('auth_tokens.access_cookie'), '', -1);
        $this->queueCookie((string) config('auth_tokens.refresh_cookie'), '', -1);
    }

    private function queueCookie(string $name, string $value, int $minutes): void
    {
        Cookie::queue(
            $name,
            $value,
            $minutes,
            (string) config('auth_tokens.cookie_path'),
            null,
            (bool) config('auth_tokens.cookie_secure'),
            true,
            false,
            (string) config('auth_tokens.cookie_same_site'),
        );
    }
}
