<?php

namespace App\Actions\Passkeys;

use App\Models\User;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction as BaseFindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Models\Passkey;

class FindPasskeyToAuthenticateAction extends BaseFindPasskeyToAuthenticateAction
{
    public function execute(string $publicKeyCredentialJson, string $passkeyOptionsJson): ?Passkey
    {
        $passkey = parent::execute($publicKeyCredentialJson, $passkeyOptionsJson);

        if (! $passkey) {
            return null;
        }

        $user = $passkey->authenticatable;

        if (! $user instanceof User) {
            return null;
        }

        if ($user->role !== 'admin' || ! $user->hasVerifiedEmail()) {
            return null;
        }

        return $passkey;
    }
}
