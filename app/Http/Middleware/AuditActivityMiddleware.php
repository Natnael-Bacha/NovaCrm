<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuditActivityMiddleware
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $status = $response->getStatusCode();

        if ($status >= Response::HTTP_BAD_REQUEST) {
            return $response;
        }

        $routeName = $request->route()?->getName();

        if (! is_string($routeName) || $routeName === '') {
            return $response;
        }

        $method = $request->method();

        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if (! $request->user() instanceof User || in_array($routeName, [
                'login',
                'login.store',
                'logout',
                'two-factor.login.store',
            ], true)) {
                return $response;
            }

            $this->audit->record('request.performed', [
                'route' => $routeName,
                'method' => $method,
                'status' => $status,
            ]);

            return $response;
        }

        if ($method === 'GET' && $request->user() instanceof User && $this->isSensitiveResource($routeName)) {
            $this->audit->record('resource.accessed', [
                'route' => $routeName,
                'method' => $method,
                'status' => $status,
            ]);
        }

        return $response;
    }

    private function isSensitiveResource(string $routeName): bool
    {
        return str_starts_with($routeName, 'admin.')
            || str_starts_with($routeName, 'supervisor.')
            || str_starts_with($routeName, 'agent.')
            || str_starts_with($routeName, 'collector.')
            || in_array($routeName, [
                'team.index',
                'security.edit',
                'profile.edit',
                'two-factor.setup',
                'password.change',
                'password.change.verify',
            ], true);
    }
}
