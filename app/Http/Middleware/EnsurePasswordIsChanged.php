<?php

namespace App\Http\Middleware;

use Closure;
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

        if ($user?->must_change_password && ! $request->routeIs(
            'password.change',
            'password.change.update',
            'verification.notice',
            'verification.verify',
            'verification.send',
            'logout',
        )) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
