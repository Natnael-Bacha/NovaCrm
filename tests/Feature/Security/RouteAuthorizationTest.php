<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\JwtRefreshController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\TwoFactorSetupController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

function securityPublicRouteNames(): array
{
    return [
        'home',
        'show.loginPage',
        'login',
        'password.request',
        'password.email',
        'password.reset',
        'password.update',
        'auth.refresh',
        'account.unlock',
        'passkeys.authentication_options',
        'passkeys.login',
        'two-factor.login',
        'two-factor.login.store',
        'well-known.passkeys',
    ];
}

function securityRouteMiddleware(Illuminate\Routing\Route $route): Collection
{
    return collect($route->gatherMiddleware());
}

test('every non-public route requires authentication', function () {
    $publicNames = securityPublicRouteNames();

    foreach (Route::getRoutes() as $route) {
        $name = $route->getName();
        $uri = $route->uri();

        if (in_array($name, $publicNames, true)
            || $uri === 'up'
            || Str::startsWith($uri, 'storage/')) {
            continue;
        }

        $authenticated = securityRouteMiddleware($route)->contains(
            fn (string $middleware): bool => $middleware === 'auth' || str_starts_with($middleware, 'auth:')
        );

        expect($authenticated)->toBeTrue(sprintf(
            'Route [%s] (%s) is missing authentication middleware.',
            $name ?? 'unnamed',
            $uri,
        ));
    }
});

test('guests cannot call the logout endpoint', function () {
    $this->postJson(route('logout'))->assertUnauthorized();
});

test('application routes are restricted to authorized roles', function () {
    $selfServiceControllers = [
        AuthController::class,
        JwtRefreshController::class,
        PasswordChangeController::class,
        TwoFactorSetupController::class,
    ];

    foreach (Route::getRoutes() as $route) {
        $action = $route->getActionName();

        if (! str_starts_with($action, 'App\Http\Controllers\\')) {
            continue;
        }

        $controller = Str::before($action, '@');

        if (str_starts_with($controller, 'App\Http\Controllers\Settings\\')
            || in_array($controller, $selfServiceControllers, true)) {
            continue;
        }

        $hasRoleRestriction = securityRouteMiddleware($route)->contains(
            fn (string $middleware): bool => str_starts_with($middleware, 'role:')
        );

        expect($hasRoleRestriction)->toBeTrue(sprintf(
            'Route [%s] (%s) is missing role-based authorization.',
            $route->getName() ?? 'unnamed',
            $route->uri(),
        ));
    }
});
