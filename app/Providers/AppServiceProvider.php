<?php

namespace App\Providers;

use App\Actions\Fortify\DisableTwoFactorAuthentication as DisableTwoFactorAuthenticationAction;
use App\Models\Action;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Project;
use App\Models\RoleChangeRequest;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\TwoFactorAuthenticationChanged;
use App\Observers\AuditActivityObserver;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Features;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\CleanupWasSuccessful;
use Spatie\Backup\Events\HealthyBackupWasFound;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (! $this->app->environment('local')) {
            config(['app.debug' => false]);
        }

        $this->app->bind(
            FortifyDisableTwoFactorAuthentication::class,
            DisableTwoFactorAuthenticationAction::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureResourceApiRateLimiting();
        $this->configureActivityAuditing();
        $this->configureSystemEventAuditing();

        Event::listen(TwoFactorAuthenticationConfirmed::class, function (TwoFactorAuthenticationConfirmed $event): void {
            $event->user->notify(new TwoFactorAuthenticationChanged(enabled: true));
            app(AuditLogger::class)->record(
                'security.two_factor.enabled',
                subject: $event->user,
                actor: $event->user,
            );
        });

        Event::listen(TwoFactorAuthenticationDisabled::class, function (TwoFactorAuthenticationDisabled $event): void {
            $event->user->notify(new TwoFactorAuthenticationChanged(enabled: false));
            app(AuditLogger::class)->record(
                'security.two_factor.disabled',
                subject: $event->user,
                actor: $event->user,
            );
        });
    }

    private function configureResourceApiRateLimiting(): void
    {
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(10)
            ->by($this->resourceThrottleKey($request, 'password-change')));

        foreach (['lead', 'unit', 'deal', 'project', 'action'] as $resource) {
            RateLimiter::for($resource.'-reads', fn (Request $request) => Limit::perMinute(20)
                ->by($this->resourceThrottleKey($request, $resource)));

            RateLimiter::for($resource.'-writes', fn (Request $request) => Limit::perHour(3)
                ->by($this->resourceThrottleKey($request, $resource)));
        }
    }

    private function resourceThrottleKey(Request $request, string $resource): string
    {
        $userId = $request->user()?->getAuthIdentifier();
        $identity = $userId === null ? 'ip:'.$request->ip() : 'user:'.$userId;

        return $resource.':'.$identity;
    }

    private function configureActivityAuditing(): void
    {
        foreach ([
            Action::class,
            Deal::class,
            Lead::class,
            Project::class,
            RoleChangeRequest::class,
            Unit::class,
            User::class,
        ] as $model) {
            $model::observe(AuditActivityObserver::class);
        }

        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $route = request()->route()?->getName();
            $secondFactorPending = Features::enabled(Features::twoFactorAuthentication())
                && $event->user->hasEnabledTwoFactorAuthentication()
                && in_array($route, ['login', 'login.store'], true);

            app(AuditLogger::class)->record(
                $secondFactorPending ? 'authentication.primary_factor_succeeded' : 'authentication.succeeded',
                ['route' => $route, 'guard' => $event->guard],
                actor: $event->user,
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $username = $event->credentials[config('fortify.username', 'email')] ?? null;

            app(AuditLogger::class)->record(
                'authentication.failed',
                ['route' => request()->route()?->getName()],
                actorUsername: is_string($username) ? $username : null,
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if (
                $event->user instanceof User
                && $event->user->hasEnabledTwoFactorAuthentication()
                && in_array(request()->route()?->getName(), ['login', 'login.store'], true)
            ) {
                app(AuditLogger::class)->record(
                    'authentication.two_factor.challenge_started',
                    actor: $event->user,
                );

                return;
            }

            app(AuditLogger::class)->record(
                'authentication.logout',
                actor: $event->user instanceof User ? $event->user : null,
            );
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->record(
                    'authentication.password_reset.succeeded',
                    subject: $event->user,
                    actor: $event->user,
                );
            }
        });

        Event::listen(Lockout::class, function (Lockout $event): void {
            $username = $event->request->input(config('fortify.username', 'email'));

            app(AuditLogger::class)->record(
                'authentication.locked_out',
                ['route' => $event->request->route()?->getName()],
                actorUsername: is_string($username) ? $username : null,
            );
            app(AuditLogger::class)->record(
                'security.alert',
                ['alert_type' => 'account_locked_out'],
                actorUsername: is_string($username) ? $username : null,
            );
        });

        Event::listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $event): void {
            app(AuditLogger::class)->record(
                'authentication.two_factor.failed',
                actor: $event->user,
            );
            app(AuditLogger::class)->record('security.alert', [
                'alert_type' => 'two_factor_authentication_failed',
            ], actor: $event->user);
        });

        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function (ValidTwoFactorAuthenticationCodeProvided $event): void {
            app(AuditLogger::class)->record(
                'authentication.two_factor.succeeded',
                actor: $event->user,
            );
        });

        Gate::after(function ($user, string $ability, $result, array $arguments): void {
            if ($result === null) {
                return;
            }

            $allowed = match (true) {
                is_bool($result) => $result,
                $result instanceof Response => $result->allowed(),
                default => null,
            };

            if ($allowed === null) {
                return;
            }

            $resource = $arguments[0] ?? null;
            $resourceType = $resource instanceof Model
                ? $resource::class
                : (is_string($resource) ? $resource : null);

            app(AuditLogger::class)->record(
                $allowed ? 'authorization.allowed' : 'authorization.denied',
                [
                    'ability' => $ability,
                    'decision' => $allowed ? 'allowed' : 'denied',
                    'resource_type' => $resourceType,
                ],
                subject: $resource instanceof Model ? $resource : null,
                actor: $user instanceof User ? $user : null,
            );
        });
    }

    private function configureSystemEventAuditing(): void
    {
        $this->configureBackupAuditing();
        Event::listen(JobFailed::class, function (JobFailed $event): void {
            app(AuditLogger::class)->record('service.failure', [
                'component' => 'queue.job',
                'connection' => $event->connectionName,
                'job_id' => $event->job->getJobId(),
                'attempts' => $event->job->attempts(),
                'exception_type' => class_basename($event->exception),
            ]);
        });

        Event::listen(WorkerStarting::class, function (WorkerStarting $event): void {
            app(AuditLogger::class)->record('system.startup', [
                'component' => 'queue.worker',
                'connection' => $event->connectionName,
                'queue' => $event->queue,
            ]);
        });

        Event::listen(WorkerStopping::class, function (WorkerStopping $event): void {
            app(AuditLogger::class)->record('system.shutdown', [
                'component' => 'queue.worker',
                'status' => $event->status,
                'reason' => $event->reason?->value,
                'jobs_processed' => $event->jobsProcessed,
            ]);

            if ($event->status !== 0) {
                app(AuditLogger::class)->record('service.failure', [
                    'component' => 'queue.worker',
                    'status' => $event->status,
                    'reason' => $event->reason?->value,
                ]);
            }
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! $this->isLongRunningCommand($event->command)) {
                return;
            }

            app(AuditLogger::class)->record('system.startup', [
                'component' => 'artisan',
                'command' => $event->command,
            ]);
        });

        Event::listen(CommandFinished::class, function (CommandFinished $event): void {
            if (! $this->isLongRunningCommand($event->command)) {
                return;
            }

            app(AuditLogger::class)->record('system.shutdown', [
                'component' => 'artisan',
                'command' => $event->command,
                'exit_code' => $event->exitCode,
            ]);

            if ($event->exitCode !== 0) {
                app(AuditLogger::class)->record('service.failure', [
                    'component' => 'artisan',
                    'command' => $event->command,
                    'exit_code' => $event->exitCode,
                ]);
            }
        });
    }

    private function isLongRunningCommand(string $command): bool
    {
        return in_array($command, [
            'horizon',
            'octane:start',
            'reverb:start',
            'schedule:work',
            'serve',
        ], true);
    }

    private function configureBackupAuditing(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! $this->isBackupCommand($event->command) || $event->command === 'backup:restore') {
                return;
            }

            app(AuditLogger::class)->record($this->backupAction($event->command, 'started'), [
                'component' => 'backup',
                'command' => $event->command,
                'input' => $this->backupCommandInput(),
            ]);
        });

        Event::listen(CommandFinished::class, function (CommandFinished $event): void {
            if (! $this->isBackupCommand($event->command) || $event->command === 'backup:restore') {
                return;
            }

            $status = $event->exitCode === 0 ? 'completed' : 'failed';

            app(AuditLogger::class)->record($this->backupAction($event->command, $status), [
                'component' => 'backup',
                'command' => $event->command,
                'exit_code' => $event->exitCode,
                'input' => $this->backupCommandInput(),
            ]);
        });

        Event::listen(BackupWasSuccessful::class, function (BackupWasSuccessful $event): void {
            app(AuditLogger::class)->record('backup.completed', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
            ]);
        });

        Event::listen(BackupHasFailed::class, function (BackupHasFailed $event): void {
            app(AuditLogger::class)->record('backup.failed', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
                'exception_type' => class_basename($event->exception),
                'message' => $this->safeExceptionMessage($event->exception),
            ]);
        });

        Event::listen(CleanupWasSuccessful::class, function (CleanupWasSuccessful $event): void {
            app(AuditLogger::class)->record('backup.cleanup.completed', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
            ]);
        });

        Event::listen(CleanupHasFailed::class, function (CleanupHasFailed $event): void {
            app(AuditLogger::class)->record('backup.cleanup.failed', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
                'exception_type' => class_basename($event->exception),
                'message' => $this->safeExceptionMessage($event->exception),
            ]);
        });

        Event::listen(HealthyBackupWasFound::class, function (HealthyBackupWasFound $event): void {
            app(AuditLogger::class)->record('backup.monitor.healthy', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
            ]);
        });

        Event::listen(UnhealthyBackupWasFound::class, function (UnhealthyBackupWasFound $event): void {
            app(AuditLogger::class)->record('backup.monitor.unhealthy', [
                'component' => 'backup',
                'disk' => $event->diskName,
                'backup_name' => $event->backupName,
                'failures' => $event->failureMessages->all(),
            ]);
        });
    }

    private function isBackupCommand(?string $command): bool
    {
        return is_string($command) && str_starts_with($command, 'backup:');
    }

    private function backupAction(string $command, string $status): string
    {
        $name = match ($command) {
            'backup:run' => 'run',
            'backup:clean' => 'cleanup',
            'backup:monitor' => 'monitor',
            'backup:list' => 'list',
            default => str_replace(':', '.', $command),
        };

        return "backup.{$name}.{$status}";
    }

    /**
     * @return array<string, mixed>
     */
    private function backupCommandInput(): array
    {
        if (! app()->runningInConsole()) {
            return [];
        }

        $argv = $_SERVER['argv'] ?? [];

        return [
            'arguments' => array_values(array_filter($argv, static fn ($value): bool => is_string($value) && $value !== '' && ! str_starts_with($value, '--'))),
            'options' => array_values(array_filter($argv, static fn ($value): bool => is_string($value) && str_starts_with($value, '--'))),
        ];
    }

    private function safeExceptionMessage(\Throwable $exception): string
    {
        return mb_substr($exception->getMessage(), 0, 500);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }
}
