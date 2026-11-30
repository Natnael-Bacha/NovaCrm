<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Redirect users who must change their password to the change-password page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof MustVerifyEmail
            || ! $user->must_change_password
            || ! $user->hasVerifiedEmail()
            || $request->routeIs(
                'password.change',
                'password.change.update',
                'password.change.verify',
                'password.change.confirm',
                'verification.notice',
                'verification.verify',
                'verification.send',
                'logout',
            )) {
            return $next($request);
        }

        return redirect()->route('password.change');
    }
}
