<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\JwtTokenService;
use Illuminate\Auth\Events\OtherDeviceLogout;

final class RevokeOtherDeviceJwtTokens
{
    public function __construct(private readonly JwtTokenService $tokens) {}

    public function handle(OtherDeviceLogout $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $family = request()->session()->get('auth_token_family');

        $this->tokens->revokeFamiliesExceptForUser(
            $user->id,
            is_string($family) && $family !== '' ? $family : null,
        );
    }
}
