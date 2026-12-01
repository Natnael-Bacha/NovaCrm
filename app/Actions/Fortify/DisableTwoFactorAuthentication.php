<?php

namespace App\Actions\Fortify;

use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as BaseDisableTwoFactorAuthentication;

class DisableTwoFactorAuthentication extends BaseDisableTwoFactorAuthentication
{
    public function __invoke($user)
    {
        if (data_get($user, 'two_factor_confirmed_at') !== null) {
            abort(403, 'Two-factor authentication is required and cannot be disabled.');
        }

        parent::__invoke($user);
    }
}
