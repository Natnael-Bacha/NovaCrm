<?php

namespace App\Listeners;

use App\Services\JwtTokenService;
use App\Support\JwtCookieManager;
use Illuminate\Auth\Events\Logout;

final class RevokeJwtTokens
{
    public function __construct(
        private readonly JwtTokenService $tokens,
        private readonly JwtCookieManager $cookies,
    ) {}

    public function handle(Logout $event): void
    {
        $family = request()->session()->get('auth_token_family');

        if (is_string($family) && $family !== '') {
            $this->tokens->revokeFamily($family);
        }

        $this->cookies->forget();
    }
}
