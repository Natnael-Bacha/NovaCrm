<?php

namespace App\Observers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

final class AuditActivityObserver
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function created(Model $model): void
    {
        $this->audit->record(
            'data.created',
            ['changes' => $this->createdValues($model)],
            $model,
        );
    }

    public function updated(Model $model): void
    {
        $changes = [];

        foreach (array_keys($model->getChanges()) as $key) {
            if ($this->isSensitiveAttribute($key) || $key === 'updated_at') {
                continue;
            }

            $changes[$key] = [
                'old' => $model->getOriginal($key),
                'new' => $model->getAttribute($key),
            ];
        }

        if ($changes === []) {
            return;
        }

        $this->audit->record(
            'data.updated',
            ['changes' => $changes],
            $model,
        );

        if ($model instanceof User) {
            $accessControlChanges = array_intersect_key($changes, array_flip(['role', 'supervisor_id']));

            if ($accessControlChanges !== []) {
                $this->audit->record(
                    'configuration.changed',
                    [
                        'scope' => 'access_control',
                        'changes' => $accessControlChanges,
                    ],
                    $model,
                );
                $this->audit->record(
                    'security.alert',
                    [
                        'alert_type' => 'access_control_changed',
                        'changed_fields' => array_keys($accessControlChanges),
                    ],
                    $model,
                );
            }
        }
    }

    public function deleted(Model $model): void
    {
        $this->audit->record(
            'data.deleted',
            ['changes' => $this->createdValues($model)],
            $model,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createdValues(Model $model): array
    {
        $values = [];

        foreach (array_keys($model->getAttributes()) as $key) {
            if (! $this->isSensitiveAttribute($key) && ! in_array($key, ['created_at', 'updated_at'], true)) {
                $values[$key] = $model->getAttribute($key);
            }
        }

        return $values;
    }

    private function isSensitiveAttribute(string $key): bool
    {
        return preg_match('/password|secret|token|recovery|credential|two_factor|remember|private_key|_hash$/i', $key) === 1;
    }
}
