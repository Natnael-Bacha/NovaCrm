<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NormalizeTwoFactorRecoveryCode
{
    public function handle(Request $request, Closure $next): Response
    {
        $submittedCode = $request->input('recovery_code');

        if (
            $request->routeIs('two-factor.login.store')
            && is_string($submittedCode)
            && $submittedCode !== ''
        ) {
            $user = User::query()->find($request->session()->get('login.id'));

            if ($user instanceof User && $user->two_factor_recovery_codes !== null) {
                $submittedCode = trim($submittedCode);
                $normalizedCode = collect($user->recoveryCodes())->first(
                    fn (string $code): bool => hash_equals(
                        strtolower($code),
                        strtolower($submittedCode),
                    ),
                );

                if ($normalizedCode !== null) {
                    $request->merge(['recovery_code' => $normalizedCode]);
                } else {
                    $request->merge(['recovery_code' => $submittedCode]);
                }
            }
        }

        return $next($request);
    }
}
