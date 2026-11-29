<?php

namespace App\Actions;

use App\Models\User;

class RecordRoleChange
{
    public function __invoke(User $user, string $previousRole): void
    {
        if ($previousRole === $user->role) {
            return;
        }

        app(RecordTeamActivity::class)(
            $user,
            'role update',
            'User role changed',
            [
                'from' => $previousRole,
                'to' => $user->role,
            ]
        );
    }
}
