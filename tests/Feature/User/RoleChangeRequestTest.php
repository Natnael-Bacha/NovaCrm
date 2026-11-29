<?php

use App\Models\ImmutableActivity;
use App\Models\RoleChangeRequest;
use App\Models\User;

test('supervisor can request a role change for an assigned team member with their password', function () {
    $supervisor = User::factory()->create(['role' => 'supervisor']);
    $teamMember = User::factory()->create([
        'role' => 'agent',
        'supervisor_id' => $supervisor->id,
    ]);

    $this->actingAs($supervisor)
        ->withSession([
            '_old_input' => [
                'user_id' => $teamMember->id,
                'role' => 'agent',
            ],
        ])
        ->get(route('supervisor.role-change-requests.index'))
        ->assertOk()
        ->assertSee($teamMember->full_name)
        ->assertSee('name="current_password"', false)
        ->assertSee('data-current-role="agent"', false)
        ->assertDontSee('<option value="agent"', false)
        ->assertSee('requestedRoleSelect.replaceChildren', false)
        ->assertSee('if (role === currentRole)', false);

    $this->post(route('supervisor.role-change-requests.store'), [
        'user_id' => $teamMember->id,
        'role' => 'collector',
    ])->assertSessionHasErrors('current_password');

    expect(RoleChangeRequest::query()->count())->toBe(0);

    $this->post(route('supervisor.role-change-requests.store'), [
        'user_id' => $teamMember->id,
        'role' => 'collector',
        'current_password' => 'password',
    ])->assertRedirect();

    expect(RoleChangeRequest::query()->sole())
        ->status->toBe('pending')
        ->requested_role->toBe('collector')
        ->requested_by->toBe($supervisor->id)
        ->user_id->toBe($teamMember->id)
        ->and(RoleChangeRequest::query()->sole()->getAttributes())->not->toHaveKey('current_password')
        ->and($teamMember->refresh()->role)->toBe('agent');
});

test('supervisor cannot request an admin role or change a user outside their team', function () {
    $supervisor = User::factory()->create(['role' => 'supervisor']);
    $teamMember = User::factory()->create([
        'role' => 'agent',
        'supervisor_id' => $supervisor->id,
    ]);
    $otherTeamMember = User::factory()->create(['role' => 'agent']);

    $this->actingAs($supervisor)
        ->post(route('supervisor.role-change-requests.store'), [
            'user_id' => $teamMember->id,
            'role' => 'admin',
            'current_password' => 'password',
        ])
        ->assertSessionHasErrors('role');

    $this->post(route('supervisor.role-change-requests.store'), [
        'user_id' => $otherTeamMember->id,
        'role' => 'collector',
        'current_password' => 'password',
    ])->assertNotFound();

    expect(RoleChangeRequest::query()->count())->toBe(0);
});

test('admin approval requires password and applies and logs the requested role', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor']);
    $teamMember = User::factory()->create([
        'role' => 'agent',
        'supervisor_id' => $supervisor->id,
    ]);
    $roleChangeRequest = RoleChangeRequest::create([
        'requested_by' => $supervisor->id,
        'user_id' => $teamMember->id,
        'requested_role' => 'collector',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.role-change-requests.index'));

    $response
        ->assertOk()
        ->assertSee($supervisor->full_name)
        ->assertSee($teamMember->full_name)
        ->assertSee('Your password to review the request')
        ->assertSee('formaction="'.route('admin.role-change-requests.approve', $roleChangeRequest).'"', false)
        ->assertSee('formaction="'.route('admin.role-change-requests.reject', $roleChangeRequest).'"', false)
        ->assertSee('!btn.form.checkValidity()', false);

    expect(substr_count($response->getContent(), 'name="current_password"'))->toBe(1);

    $this->put(route('admin.role-change-requests.approve', $roleChangeRequest))
        ->assertSessionHasErrors('current_password');

    $this->put(route('admin.role-change-requests.approve', $roleChangeRequest), [
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($roleChangeRequest->refresh()->status)->toBe('pending')
        ->and($teamMember->refresh()->role)->toBe('agent');

    $this->put(route('admin.role-change-requests.approve', $roleChangeRequest), [
        'current_password' => 'password',
    ])->assertRedirect();

    expect($roleChangeRequest->refresh()->status)->toBe('approved')
        ->and($roleChangeRequest->reviewed_by)->toBe($admin->id)
        ->and($teamMember->refresh()->role)->toBe('collector');

    $activity = ImmutableActivity::query()->inLog('role_changes')->sole();

    expect($activity->causer->is($admin))->toBeTrue()
        ->and($activity->subject->is($teamMember))->toBeTrue()
        ->and($activity->getExtraProperty('from'))->toBe('agent')
        ->and($activity->getExtraProperty('to'))->toBe('collector');
});

test('role requests cannot be reviewed twice and only admins can review', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent']);
    $roleChangeRequest = RoleChangeRequest::create([
        'user_id' => $agent->id,
        'requested_role' => 'collector',
        'status' => 'pending',
    ]);

    $this->actingAs($agent)
        ->put(route('admin.role-change-requests.approve', $roleChangeRequest), [
            'current_password' => 'password',
        ])
        ->assertForbidden();

    $this->get(route('supervisor.role-change-requests.index'))->assertForbidden();

    $this->actingAs($admin)
        ->put(route('admin.role-change-requests.reject', $roleChangeRequest))
        ->assertSessionHasErrors('current_password');

    $this->put(route('admin.role-change-requests.reject', $roleChangeRequest), [
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($roleChangeRequest->refresh()->status)->toBe('pending');

    $this->put(route('admin.role-change-requests.reject', $roleChangeRequest), [
        'current_password' => 'password',
    ])->assertRedirect();

    expect($roleChangeRequest->refresh()->status)->toBe('rejected');

    $this->put(route('admin.role-change-requests.approve', $roleChangeRequest), [
        'current_password' => 'password',
    ])->assertStatus(422);

    expect($agent->refresh()->role)->toBe('agent');
});

test('admin approval rejects a request for the admin role even if the request record is altered', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent']);
    $roleChangeRequest = RoleChangeRequest::create([
        'user_id' => $agent->id,
        'requested_role' => 'admin',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.role-change-requests.approve', $roleChangeRequest), [
            'current_password' => 'password',
        ])
        ->assertStatus(422);

    expect($agent->refresh()->role)->toBe('agent')
        ->and($roleChangeRequest->refresh()->status)->toBe('pending');
});
