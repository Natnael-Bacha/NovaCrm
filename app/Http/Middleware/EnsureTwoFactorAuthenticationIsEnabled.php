<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTwoFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! Features::enabled(Features::twoFactorAuthentication())) {
            return $next($request);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        if ($request->routeIs(
            'auth.refresh',
            'two-factor.*',
            'logout',
            'verification.*',
            'password.change',
            'password.change.*',
            'password.confirm*',
            'security.edit',
        )) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Two-factor authentication enrollment is required.');
        }

        return redirect()->route('two-factor.setup');
    }
}
