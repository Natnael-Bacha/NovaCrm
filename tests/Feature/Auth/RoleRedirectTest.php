<?php

use App\Models\User;

test('verified users are redirected to an existing page for their role', function (string $role, string $routeName) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route($routeName));
})->with([
    ['admin', 'adminDashboard'],
    ['supervisor', 'supervisor.leads'],
    ['agent', 'agent.leads'],
    ['collector', 'collector.deals'],
]);

test('login redirects each role to an existing page', function (string $role, string $routeName) {
    $user = User::factory()->withoutTwoFactor()->create(['role' => $role]);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route($routeName));
})->with([
    ['admin', 'adminDashboard'],
    ['supervisor', 'supervisor.leads'],
    ['agent', 'agent.leads'],
    ['collector', 'collector.deals'],
]);
