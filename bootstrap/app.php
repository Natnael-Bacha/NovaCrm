<?php

use App\Http\Middleware\AuditActivityMiddleware;
use App\Http\Middleware\AuthenticateJwtTokens;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureTwoFactorAuthenticationIsEnabled;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\ThrottlePasswordResetRequests;
use App\Console\Commands\VerifyActivityLogIntegrity;
use App\Console\Commands\PruneActivityLogs;
use App\Console\Commands\EscalateSecurityAlerts;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        VerifyActivityLogIntegrity::class,
        PruneActivityLogs::class,
        EscalateSecurityAlerts::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'jwt_access', 'jwt_refresh']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ThrottlePasswordResetRequests::class,
            AuthenticateJwtTokens::class,
            EnsurePasswordIsChanged::class,
            EnsureEmailIsVerified::class,
            EnsureTwoFactorAuthenticationIsEnabled::class,
            AuditActivityMiddleware::class,
        ]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception): void {
            if ($exception instanceof AuthorizationException) {
                return;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            if ($status < 500) {
                return;
            }

            app(AuditLogger::class)->record('service.failure', [
                'exception_type' => class_basename($exception),
                'route' => request()->route()?->getName(),
                'status_code' => $status,
            ]);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'new_password',
            'new_password_confirmation',
            'otp',
            'token',
            'secret',
            'g-recaptcha-response',
        ]);

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($exception instanceof AuthorizationException) {
                return null;
            }

            if (! $exception instanceof HttpExceptionInterface || $exception->getStatusCode() !== 403) {
                return null;
            }

            app(AuditLogger::class)->record('authorization.denied', [
                'route' => $request->route()?->getName(),
                'exception' => class_basename($exception),
            ]);

            return null;
        });
    })->create();
