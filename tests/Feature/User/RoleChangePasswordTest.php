<?php

use App\Models\ImmutableActivity;
use App\Models\User;

test('admin must confirm their password before changing a user role', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $user = User::factory()->create(['role' => 'agent']);

    $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Confirm Role Change')
        ->assertSee('name="current_password"', false);

    $this->put(route('updateRole', $user), [
        'role' => 'supervisor',
    ])
        ->assertSessionHasErrors('current_password');

    expect($user->refresh()->role)->toBe('agent');

    $this->put(route('updateRole', $user), [
        'role' => 'supervisor',
        'current_password' => 'wrong-password',
    ])
        ->assertSessionHasErrors('current_password');

    expect($user->refresh()->role)->toBe('agent');

    $this->put(route('updateRole', $user), [
        'role' => 'supervisor',
        'current_password' => 'password',
    ])->assertRedirect();

    expect($user->refresh()->role)->toBe('supervisor');

    $activity = ImmutableActivity::query()->inLog('role_changes')->sole();
    $configurationChange = ImmutableActivity::query()
        ->where('event', 'configuration.changed')
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->sole();
    $securityAlert = ImmutableActivity::query()
        ->where('event', 'security.alert')
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->sole();
    $configurationChanges = $configurationChange->getExtraProperty('changes');

    expect($activity->causer->is($admin))->toBeTrue()
        ->and($activity->subject->is($user))->toBeTrue()
        ->and($activity->reason)->toBe('role update')
        ->and($activity->getExtraProperty('from'))->toBe('agent')
        ->and($activity->getExtraProperty('to'))->toBe('supervisor')
        ->and($configurationChange->getExtraProperty('scope'))->toBe('access_control')
        ->and($configurationChanges['role']['old'])->toBe('agent')
        ->and($configurationChanges['role']['new'])->toBe('supervisor')
        ->and($securityAlert->getExtraProperty('alert_type'))->toBe('access_control_changed');
});

test('changing a user to agent requires supervisor assignment before password confirmation', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor']);
    $user = User::factory()->create(['role' => 'collector']);

    $response = $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Assign a Supervisor')
        ->assertSee('function continueRoleChange()', false)
        ->assertSee('pendingRoleSelect.value = pendingRoleSelect.dataset.currentRole', false)
        ->assertSee("document.getElementById('roleChangeSupervisor').value = ''", false);

    $html = $response->getContent();
    expect(strpos($html, 'id="roleChangeSupervisorStep"'))
        ->toBeLessThan(strpos($html, 'id="roleChangePasswordStep"'));

    $this->put(route('updateRole', $user), [
        'role' => 'agent',
        'current_password' => 'password',
    ])->assertSessionHasErrors('supervisor_id');

    $this->put(route('updateRole', $user), [
        'role' => 'agent',
        'supervisor_id' => $supervisor->id,
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($user->refresh()->role)->toBe('collector')
        ->and($user->supervisor_id)->toBeNull();

    $this->put(route('updateRole', $user), [
        'role' => 'agent',
        'supervisor_id' => $supervisor->id,
        'current_password' => 'password',
    ])->assertRedirect();

    expect($user->refresh()->role)->toBe('agent')
        ->and($user->supervisor_id)->toBe($supervisor->id);
});

test('role change supervisor dropdown excludes the user being changed and rejects self assignment', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $user = User::factory()->create(['role' => 'supervisor']);

    $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('data-user-id="'.$user->id.'"', false)
        ->assertSee('option.value === select.dataset.userId', false);

    $this->put(route('updateRole', $user), [
        'role' => 'agent',
        'supervisor_id' => $user->id,
        'current_password' => 'password',
    ])->assertSessionHasErrors('supervisor_id');

    expect($user->refresh()->role)->toBe('supervisor')
        ->and($user->supervisor_id)->toBeNull();
});

test('editing a user requires the admin password and does not store it', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => 'p<ass>word',
    ]);
    $user = User::factory()->create(['role' => 'agent']);

    $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('id="editCurrentPassword"', false)
        ->assertSee('id="deleteCurrentPassword"', false)
        ->assertSee('id="reassignCurrentPassword"', false);

    $payload = [
        'full_name' => $user->full_name,
        'email' => $user->email,
        'monthly_target' => $user->monthly_target,
        'role' => 'supervisor',
    ];

    $this->put(route('updateUser', $user), $payload)
        ->assertSessionHasErrors('current_password');

    $this->put(route('updateUser', $user), [
        ...$payload,
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($user->refresh()->role)->toBe('agent');

    $this->put(route('updateUser', $user), [
        ...$payload,
        'current_password' => 'p<ass>word',
    ])
        ->assertRedirect();

    expect($user->refresh()->role)->toBe('supervisor')
        ->and($user->getAttributes())->not->toHaveKey('current_password')
        ->and(ImmutableActivity::query()
            ->inLog('role_changes')
            ->sole()
            ->getExtraProperty('to'))->toBe('supervisor');
});

test('supervisor reassignment requires the admin password before changing a role', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => 'p<ass>word',
    ]);
    $oldSupervisor = User::factory()->create(['role' => 'supervisor']);
    $newSupervisor = User::factory()->create(['role' => 'supervisor']);
    $agent = User::factory()->create([
        'role' => 'agent',
        'supervisor_id' => $oldSupervisor->id,
    ]);

    $this->actingAs($admin)
        ->put(route('changeSupervisors'), [
            'old_supervisor' => $oldSupervisor->id,
            'new_supervisor' => $newSupervisor->id,
            'new_role' => 'admin',
        ])
        ->assertSessionHasErrors('current_password');

    expect($oldSupervisor->refresh()->role)->toBe('supervisor');

    $this->put(route('changeSupervisors'), [
        'old_supervisor' => $oldSupervisor->id,
        'new_supervisor' => $newSupervisor->id,
        'new_role' => 'admin',
        'current_password' => 'p<ass>word',
    ])->assertRedirect(route('team.index'));

    expect($oldSupervisor->refresh()->role)->toBe('admin')
        ->and($agent->refresh()->supervisor_id)->toBe($newSupervisor->id);

    expect(ImmutableActivity::query()
        ->inLog('role_changes')
        ->where('subject_id', $oldSupervisor->id)
        ->sole()
        ->getExtraProperty('to'))->toBe('admin');
});

test('role activity history is admin-only and has no write routes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent']);

    $this->actingAs($admin)
        ->get(route('admin.activity-log'))
        ->assertOk()
        ->assertSee('Read-only record of authentication, access, administration, and data changes.');

    $this->put(route('admin.activity-log'))->assertMethodNotAllowed();
    $this->delete(route('admin.activity-log'))->assertMethodNotAllowed();

    $this->actingAs($agent)
        ->get(route('admin.activity-log'))
        ->assertForbidden();
});

test('activity records cannot be updated or deleted through the model or builder', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $user = User::factory()->create(['role' => 'agent']);

    $activity = activity('role_changes')
        ->performedOn($user)
        ->causedBy($admin)
        ->withProperties(['from' => 'agent', 'to' => 'supervisor'])
        ->log('User role changed');

    expect(fn () => $activity->update(['description' => 'tampered']))
        ->toThrow(LogicException::class);
    expect(fn () => $activity->delete())->toThrow(LogicException::class);
    expect(fn () => ImmutableActivity::query()->whereKey($activity->id)->update([
        'description' => 'tampered',
    ]))->toThrow(LogicException::class);
    expect(fn () => ImmutableActivity::query()->whereKey($activity->id)->delete())
        ->toThrow(LogicException::class);

    expect($activity->fresh()->description)->toBe('User role changed')
        ->and(ImmutableActivity::query()->whereKey($activity->id)->exists())->toBeTrue();
});
