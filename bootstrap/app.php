<?php

use App\Console\Commands\EscalateSecurityAlerts;
use App\Console\Commands\PruneActivityLogs;
use App\Console\Commands\VerifyActivityLogIntegrity;
use App\Http\Middleware\AuditActivityMiddleware;
use App\Http\Middleware\AuthenticateJwtTokens;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureTwoFactorAuthenticationIsEnabled;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitRequestBodySize;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\ThrottlePasswordResetRequests;
use App\Logging\ExceptionLogger;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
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
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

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
            'request.body-limit' => LimitRequestBodySize::class,
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception) {
            if ($exception instanceof AuthorizationException) {
                return;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            if ($status < 500) {
                return;
            }

            app(ExceptionLogger::class)->report($exception, $status);

            try {
                app(AuditLogger::class)->record('service.failure', [
                    'exception_type' => class_basename($exception),
                    'route' => request()->route()?->getName(),
                    'status_code' => $status,
                ]);
            } catch (Throwable $auditException) {
                Log::warning('Service failure could not be recorded in the audit log.', [
                    'exception' => $auditException::class,
                ]);
            }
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

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof HttpResponseException) {
                return null;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            if ($status < 500) {
                return null;
            }

            $headers = $exception instanceof HttpExceptionInterface
                ? $exception->getHeaders()
                : [];

            $user = $request->user();

            if ($request->routeIs('adminDashboard')
                && $user instanceof User
                && $user->role === 'admin'
                && config('app.dashboard_show_errors')) {
                $message = $exception instanceof QueryException
                    ? $exception->getPrevious()?->getMessage() ?? 'A database query failed.'
                    : $exception->getMessage();

                return response()->view('errors.dashboard-debug', [
                    'exceptionClass' => $exception::class,
                    'message' => substr($message, 0, 2000),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ], $status, $headers);
            }

            if (($request->expectsJson() || $request->is('api/*')) && ! $request->header('X-Inertia')) {
                return response()->json(['message' => 'Server Error'], $status, $headers);
            }

            return response()->view('errors.500', [], $status, $headers);
        });
    })->create();
