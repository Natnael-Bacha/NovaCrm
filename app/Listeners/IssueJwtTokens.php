<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\JwtTokenService;
use App\Support\JwtCookieManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Str;

final class IssueJwtTokens
{
    public function __construct(
        private readonly JwtTokenService $tokens,
        private readonly JwtCookieManager $cookies,
    ) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $session = request()->session();
        $authAt = (int) now()->timestamp;

        $session->put('auth_session_id', Str::random(40));
        $session->put('auth_started_at', $authAt);
        $session->put('last_activity_at', $authAt);

        $pair = $this->tokens->issuePair($user, (string) $session->get('auth_session_id'), $authAt);

        $session->put('auth_token_family', $pair->family);

        $this->cookies->queue($pair->accessToken, $pair->refreshToken);
    }
}
