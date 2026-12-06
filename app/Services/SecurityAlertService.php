<?php

namespace App\Services;

use App\Models\ImmutableActivity;
use App\Models\SecurityAlert;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class SecurityAlertService
{
    private const FAILURE_EVENTS = [
        'authentication.failed',
        'authentication.two_factor.failed',
    ];

    private const FAILED_SIGN_IN_THRESHOLD = 5;

    private const FAILED_SIGN_IN_WINDOW_MINUTES = 10;

    private const REMINDER_INTERVAL_MINUTES = 15;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function handleAuditEvent(
        string $action,
        array $properties,
        ?string $actorUsername,
        ?string $ipAddress,
    ): void {
        if (in_array($action, self::FAILURE_EVENTS, true)) {
            $this->observeFailedSignIn($actorUsername, $ipAddress);

            return;
        }

        if ($action === 'service.failure') {
            $component = is_string($properties['component'] ?? null)
                ? $properties['component']
                : 'application';

            $this->raiseAlert(
                fingerprint: $this->fingerprint('service.failure|'.$component),
                type: 'service_failure',
                severity: 'high',
                title: 'Service failure reported',
                summary: 'A service or application component reported a failure. Review the audit log and restore normal service.',
                metadata: $properties,
            );

            return;
        }

        if ($action !== 'security.alert') {
            return;
        }

        $type = is_string($properties['alert_type'] ?? null)
            ? $properties['alert_type']
            : 'security_event';

        if ($type === 'two_factor_authentication_failed') {
            return;
        }

        $this->raiseAlert(
            fingerprint: $this->fingerprint('security.alert|'.$type),
            type: $type,
            severity: in_array($type, ['account_locked_out', 'access_control_changed'], true)
                ? 'critical'
                : 'high',
            title: match ($type) {
                'account_locked_out' => 'Account locked after repeated failed sign-ins',
                'access_control_changed' => 'Access control settings changed',
                default => 'Security alert',
            },
            summary: match ($type) {
                'account_locked_out' => 'An account was locked after repeated failed sign-ins. Verify the activity and secure the affected account.',
                'access_control_changed' => 'A user role or supervisor assignment changed. Verify the change was authorized.',
                default => 'A security-relevant event requires administrator review.',
            },
            metadata: [
                ...$properties,
                'actor_username' => $actorUsername,
                'source_ip' => $ipAddress,
            ],
        );
    }

    public function escalateUnacknowledgedAlerts(): int
    {
        $cutoff = now()->subMinutes(self::REMINDER_INTERVAL_MINUTES);
        $dueAlerts = SecurityAlert::query()
            ->where('status', 'open')
            ->whereNotNull('last_notified_at')
            ->where('last_notified_at', '<=', $cutoff)
            ->orderBy('last_notified_at')
            ->limit(100)
            ->get();
        $escalated = 0;

        foreach ($dueAlerts as $candidate) {
            $alert = DB::transaction(function () use ($candidate, $cutoff): ?SecurityAlert {
                $alert = SecurityAlert::query()->whereKey($candidate->id)->lockForUpdate()->first();

                if (
                    $alert === null
                    || $alert->status !== 'open'
                    || $alert->last_notified_at === null
                    || $alert->last_notified_at->gt($cutoff)
                ) {
                    return null;
                }

                $alert->last_notified_at = now();
                $alert->escalation_count++;
                $alert->save();

                return $alert;
            });

            if ($alert === null) {
                continue;
            }

            $this->notifyAdmins($alert, escalation: true);
            app(AuditLogger::class)->record('security.alert.escalated', [
                'alert_id' => $alert->id,
                'alert_type' => $alert->alert_type,
                'severity' => $alert->severity,
                'escalation_count' => $alert->escalation_count,
            ], subject: $alert);
            $escalated++;
        }

        return $escalated;
    }

    private function observeFailedSignIn(?string $username, ?string $ipAddress): void
    {
        $since = now()->subMinutes(self::FAILED_SIGN_IN_WINDOW_MINUTES);
        $cryptography = app(ActivityLogCryptography::class);

        foreach ([
            'account' => $username,
            'source_ip' => $ipAddress,
        ] as $dimension => $identifier) {
            if (! is_string($identifier) || trim($identifier) === '') {
                continue;
            }

            $searchHashes = $cryptography->searchHashes($identifier);
            $exactHash = $searchHashes[0] ?? null;

            if ($exactHash === null) {
                continue;
            }

            $occurrences = ImmutableActivity::query()
                ->where('log_name', 'audit')
                ->whereIn('event', self::FAILURE_EVENTS)
                ->where('created_at', '>=', $since)
                ->where('search_index', 'like', '%'.$exactHash.'%')
                ->count();

            if ($occurrences < self::FAILED_SIGN_IN_THRESHOLD) {
                continue;
            }

            $this->raiseAlert(
                fingerprint: $this->fingerprint('repeated_failed_sign_ins|'.$dimension.'|'.mb_strtolower($identifier)),
                type: 'repeated_failed_sign_ins',
                severity: 'high',
                title: 'Repeated failed sign-ins detected',
                summary: sprintf(
                    'At least %d failed sign-ins for the same account or source IP were recorded within %d minutes. Verify the source and secure the affected account.',
                    self::FAILED_SIGN_IN_THRESHOLD,
                    self::FAILED_SIGN_IN_WINDOW_MINUTES,
                ),
                metadata: [
                    'matching_dimension' => $dimension,
                    'username' => $dimension === 'account' ? $identifier : null,
                    'source_ip' => $dimension === 'source_ip' ? $identifier : $ipAddress,
                ],
                occurrenceCount: $occurrences,
            );

            return;
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function raiseAlert(
        string $fingerprint,
        string $type,
        string $severity,
        string $title,
        string $summary,
        array $metadata,
        int $occurrenceCount = 1,
    ): void {
        try {
            [$alert, $notify] = DB::transaction(fn (): array => $this->persistAlert(
                $fingerprint,
                $type,
                $severity,
                $title,
                $summary,
                $metadata,
                $occurrenceCount,
            ));
        } catch (UniqueConstraintViolationException) {
            [$alert, $notify] = DB::transaction(fn (): array => $this->persistAlert(
                $fingerprint,
                $type,
                $severity,
                $title,
                $summary,
                $metadata,
                $occurrenceCount,
            ));
        }

        if ($notify) {
            $this->notifyAdmins($alert);
            app(AuditLogger::class)->record('security.alert.raised', [
                'alert_id' => $alert->id,
                'alert_type' => $alert->alert_type,
                'severity' => $alert->severity,
                'occurrence_count' => $alert->occurrence_count,
            ], subject: $alert);
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{SecurityAlert, bool}
     */
    private function persistAlert(
        string $fingerprint,
        string $type,
        string $severity,
        string $title,
        string $summary,
        array $metadata,
        int $occurrenceCount,
    ): array {
        $now = now();
        $alert = SecurityAlert::query()
            ->where('fingerprint', $fingerprint)
            ->lockForUpdate()
            ->first();

        if ($alert === null) {
            $alert = SecurityAlert::query()->create([
                'fingerprint' => $fingerprint,
                'alert_type' => $type,
                'severity' => $severity,
                'title' => $title,
                'summary' => $summary,
                'metadata' => $metadata,
                'occurrence_count' => $occurrenceCount,
                'status' => 'open',
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'last_notified_at' => $now,
            ]);

            return [$alert, true];
        }

        $reopened = $alert->status !== 'open';
        $alert->fill([
            'alert_type' => $type,
            'severity' => $severity,
            'title' => $title,
            'summary' => $summary,
            'metadata' => $metadata,
            'occurrence_count' => $reopened
                ? $occurrenceCount
                : max($alert->occurrence_count + 1, $occurrenceCount),
            'status' => 'open',
            'last_seen_at' => $now,
        ]);

        if ($reopened) {
            $alert->first_seen_at = $now;
            $alert->last_notified_at = $now;
            $alert->escalation_count = 0;
            $alert->acknowledged_by = null;
            $alert->acknowledged_at = null;
            $alert->resolved_by = null;
            $alert->resolved_at = null;
        }

        $alert->save();

        return [$alert, $reopened];
    }

    private function notifyAdmins(SecurityAlert $alert, bool $escalation = false): void
    {
        $admins = User::query()->where('role', 'admin')->get();

        if ($admins->isEmpty()) {
            Log::warning('Security alert has no administrator recipients.', [
                'security_alert_id' => $alert->id,
            ]);

            return;
        }

        foreach ($admins as $admin) {
            try {
                $admin->notify(new SecurityAlertNotification($alert, $escalation));
            } catch (TransportExceptionInterface $exception) {
                Log::error('Security alert email could not be delivered.', [
                    'security_alert_id' => $alert->id,
                    'exception_type' => class_basename($exception),
                ]);
            }
        }
    }

    private function fingerprint(string $value): string
    {
        $key = hash_hkdf(
            'sha256',
            app('encrypter')->getKey(),
            32,
            'security-alert-fingerprint-v1',
        );

        return hash_hmac('sha256', mb_strtolower(trim($value)), $key);
    }
}
