<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        if (! Auth::check()) {
            $this->audit->record('authorization.denied', [
                'route' => $request->route()?->getName(),
                'required_roles' => $roles,
            ]);

            return redirect('/login');
        }

        if (! in_array(Auth::user()->role, $roles)) {
            abort(403);
        }

        $this->audit->record('authorization.allowed', [
            'route' => $request->route()?->getName(),
            'required_roles' => $roles,
            'decision' => 'allowed',
        ]);

        return $next($request);
    }
}
