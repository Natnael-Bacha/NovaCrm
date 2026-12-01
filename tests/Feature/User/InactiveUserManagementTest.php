<?php

use App\Models\ImmutableActivity;
use App\Models\User;

test('successful password login records the last login time', function () {
    $user = User::factory()->withoutTwoFactor()->create();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/agent/leads');

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('team page shows last login and an inactive removal action for eligible members', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $inactiveUser = User::factory()->create([
        'last_login_at' => now()->subMonths(4),
    ]);
    $activeUser = User::factory()->create([
        'last_login_at' => now()->subMonths(2),
    ]);

    $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Last Login')
        ->assertSee('Inactive 3+ months')
        ->assertSee(route('deleteInactiveUser', $inactiveUser))
        ->assertDontSee(route('deleteInactiveUser', $activeUser));
});

test('only members inactive for at least three months can be removed with password confirmation', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => 'admin-password',
    ]);
    $inactiveUser = User::factory()->create([
        'last_login_at' => now()->subMonths(4),
    ]);
    $activeUser = User::factory()->create([
        'last_login_at' => now()->subMonths(2),
    ]);

    $this->actingAs($admin)
        ->put(route('deleteInactiveUser', $inactiveUser))
        ->assertSessionHasErrors('current_password');

    $this->put(route('deleteInactiveUser', $activeUser), [
        'current_password' => 'admin-password',
    ])->assertSessionHas('error');

    expect($inactiveUser->fresh())->not->toBeNull()
        ->and($activeUser->fresh())->not->toBeNull();

    $this->put(route('deleteInactiveUser', $inactiveUser), [
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($inactiveUser->fresh())->not->toBeNull();

    $this->put(route('deleteInactiveUser', $inactiveUser), [
        'current_password' => 'admin-password',
    ])->assertRedirect();

    expect($inactiveUser->fresh())->toBeNull()
        ->and(ImmutableActivity::query()->inLog('role_changes')->sole()->reason)
        ->toBe('removal');
});

test('never-logged-in members become eligible after three months from creation', function () {
    $inactiveUser = User::factory()->create([
        'last_login_at' => null,
        'created_at' => now()->subMonths(4),
    ]);
    $recentUser = User::factory()->create([
        'last_login_at' => null,
        'created_at' => now()->subMonths(2),
    ]);

    expect($inactiveUser->isInactiveForThreeMonths())->toBeTrue()
        ->and($recentUser->isInactiveForThreeMonths())->toBeFalse();
});
