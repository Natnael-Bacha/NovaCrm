<?php

namespace App\Actions;

use App\Models\User;

class RecordTeamActivity
{
    /** @param array<string, mixed> $properties */
    public function __invoke(User $user, string $reason, string $description, array $properties = []): void
    {
        activity('role_changes')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->tap(function ($activity) use ($reason) {
                $activity->reason = $reason;
                $activity->ip_address = request()->ip();
                $activity->actor_username = auth()->user()?->email;
            })
            ->withProperties(array_merge([
                'full_name' => $user->full_name,
                'email' => $user->email,
                'role' => $user->role,
            ], $properties))
            ->log($description);
    }
}
