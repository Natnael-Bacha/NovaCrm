<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

test('resource endpoints have size limits and resource-specific rate limits', function () {
    $routesByLimiter = [
        'lead-reads' => ['admin.pipeline', 'leads', 'supervisor.leads', 'agent.leads'],
        'lead-writes' => ['createLead', 'updateLead', 'updateLeadStatus', 'deleteLead', 'deleteInactiveLead'],
        'unit-reads' => ['admin.units'],
        'unit-writes' => ['createUnit', 'updateUnit', 'deleteUnit'],
        'deal-reads' => ['admin.deals', 'agent.deals', 'collector.deals'],
        'deal-writes' => ['createDeal', 'updateDeal', 'deleteDeal', 'updateDealPaymentStatus'],
        'project-reads' => ['getProjects', 'projects.edit'],
        'project-writes' => ['createProject', 'updateProject', 'deleteProject'],
        'action-reads' => ['admin.actions', 'supervisor.actions', 'agent.actions'],
        'action-writes' => ['createAction', 'updateAction', 'deleteAction', 'updateActionActivity', 'updateActionStatus'],
    ];

    foreach ($routesByLimiter as $limiter => $routeNames) {
        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            expect($route)->not->toBeNull("Route [{$routeName}] must exist.");

            $middleware = $route->gatherMiddleware();
            expect($middleware)->toContain('request.body-limit')
                ->and($middleware)->toContain('throttle:'.$limiter);
        }
    }
});

test('resource writes are limited to three per hour per user and per resource', function () {
    Cache::flush();
    $user = User::factory()->create(['role' => 'admin']);
    $this->actingAs($user);

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->postJson(route('createProject'), [])->assertUnprocessable();
    }

    $this->postJson(route('createProject'), [])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    $this->postJson(route('createLead'), [])->assertUnprocessable();

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->postJson(route('createProject'), [])
        ->assertUnprocessable();
});

test('resource reads are limited to twenty per minute per user', function () {
    Cache::flush();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->get(route('getProjects'))->assertOk();
    }

    $this->get(route('getProjects'))
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

test('resource request bodies larger than one mebibyte are rejected', function () {
    Cache::flush();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $this->postJson(route('createProject'), [
        'payload' => str_repeat('x', 1_048_577),
    ])->assertStatus(413);
});
