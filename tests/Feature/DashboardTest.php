<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get('/admin/dashboard');
    $response->assertRedirect('/login');
});

test('authenticated admin users can visit the dashboard', function () {
    $user = User::factory()->create(['role' => 'admin']);
    $this->actingAs($user);

    $response = $this->get('/admin/dashboard');
    $response->assertOk();
    $response->assertSee('id="unitStatusChart"', false);
    $response->assertSee('id="leadPipelineChart"', false);
    $response->assertSee('id="salesTrendChart"', false);
    $response->assertSee('id="leadSourcesChart"', false);
    $response->assertSee('id="projectProgressChart"', false);
    $response->assertSee('window.dashboardCharts', false);
});

test('non-admin authenticated users cannot access the dashboard', function () {
    $user = User::factory()->create(['role' => 'agent']);
    $this->actingAs($user);

    $response = $this->get('/admin/dashboard');
    $response->assertForbidden();
});

test('admin dashboard shows security metrics and recent audit trends', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $events = [
        'authentication.succeeded',
        'authentication.failed',
        'security.alert',
        'authorization.denied',
        'service.failure',
    ];

    foreach ($events as $event) {
        activity('audit')
            ->event($event)
            ->tap(function ($activity): void {
                $activity->actor_username = 'security-monitor@example.com';
                $activity->ip_address = '203.0.113.42';
                $activity->created_at = now()->subDay();
            })
            ->log($event);
    }

    $response = $this->actingAs($admin)->get('/admin/dashboard');

    $response->assertOk()
        ->assertSee('Security Monitoring')
        ->assertSee('securityTrendChart', false)
        ->assertSee('Review full audit log')
        ->assertViewHas('securityStats', fn (array $stats) => $stats['successful_sign_ins_24h'] === 1
            && $stats['failed_sign_ins_24h'] === 1
            && $stats['security_alerts_7d'] === 1
            && $stats['access_denials_7d'] === 1
            && $stats['service_failures_7d'] === 1)
        ->assertViewHas('charts', function (array $charts): bool {
            $failedSignIns = collect($charts['securityTrends']['series'])
                ->firstWhere('name', 'Failed sign-ins');
            $alerts = collect($charts['securityTrends']['series'])
                ->firstWhere('name', 'Security alerts');

            return array_sum($failedSignIns['data']) === 1
                && array_sum($alerts['data']) === 1;
        })
        ->assertViewHas('recentSecurityActivity', fn ($activities) => $activities
            ->contains(fn ($activity) => $activity->event === 'authentication.failed'));
});
