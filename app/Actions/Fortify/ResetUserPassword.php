<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\AccountRecoveryVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'otp' => ['required', 'string', 'size:6', 'regex:/^\d{6}$/'],
            'password' => $this->passwordRules(),
        ])->validate();

        $this->verifyRecoveryCode($user, (string) $input['otp']);

        $user->forceFill([
            'password' => $input['password'],
        ])->save();
    }

    private function verifyRecoveryCode(User $user, string $code): void
    {
        $verification = AccountRecoveryVerification::query()
            ->where('user_id', $user->id)
            ->latest()
            ->first();

        $expiresAt = $verification
            ? CarbonImmutable::parse((string) $verification->expires_at)
            : null;
        $isExpired = $expiresAt === null || $expiresAt->isPast();

        if ($verification
            && ! $isExpired
            && $verification->attempts < 5
            && hash_equals((string) $verification->code_hash, hash('sha256', $code))
        ) {
            $verification->delete();

            return;
        }

        if ($verification && ($isExpired || $verification->attempts >= 5)) {
            $verification->delete();
        } elseif ($verification) {
            $verification->increment('attempts');
        }

        throw ValidationException::withMessages([
            'otp' => __('The recovery code is invalid or has expired.'),
        ]);
    }
}
