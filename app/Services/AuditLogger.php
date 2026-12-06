<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        string $action,
        array $properties = [],
        ?Model $subject = null,
        ?User $actor = null,
        ?string $actorUsername = null,
        string $logName = 'audit',
    ): void {
        if ($actor === null && Auth::user() instanceof User) {
            $actor = Auth::user();
        }

        if ($actor !== null) {
            $actorUsername ??= $actor->email;
        }
        $safeProperties = $this->sanitizeProperties($properties);
        $activity = activity($logName)
            ->event($action)
            ->withProperties($safeProperties);

        if ($actor instanceof User) {
            $activity->causedBy($actor);
        }

        if ($subject !== null) {
            $activity->performedOn($subject);
        }

        $activity
            ->tap(function ($activity) use ($actorUsername): void {
                $activity->actor_username = $actorUsername;
                $activity->ip_address = request()->ip();
            })
            ->log($action);

        app(SecurityAlertService::class)->handleAuditEvent(
            $action,
            $safeProperties,
            $actorUsername,
            request()->ip(),
        );
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function sanitizeProperties(array $properties): array
    {
        $safeProperties = [];

        foreach ($properties as $key => $value) {
            if (preg_match('/password|secret|token|recovery|credential|two_factor|remember|private_key/i', (string) $key)) {
                continue;
            }

            if (is_array($value)) {
                $value = $this->sanitizeProperties($value);
            }

            $safeProperties[$key] = $value;
        }

        return $safeProperties;
    }
}
