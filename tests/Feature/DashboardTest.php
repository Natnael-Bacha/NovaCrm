<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

test('asset URLs use HTTPS behind a trusted TLS proxy', function () {
    Route::get('/test/proxy-asset-url', function (Request $request) {
        return response()->json([
            'secure' => $request->isSecure(),
            'asset' => asset('build/assets/dashboard.js'),
        ]);
    });

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders([
            'X-Forwarded-Port' => '443',
            'X-Forwarded-Proto' => 'https',
        ])
        ->get('/test/proxy-asset-url')
        ->assertOk()
        ->assertExactJson([
            'secure' => true,
            'asset' => 'https://localhost/build/assets/dashboard.js',
        ]);
});

test('dashboard exception details are shown only to admins when enabled', function () {
    config(['app.dashboard_show_errors' => true]);

    Route::get('/test/dashboard-error', function () {
        throw new RuntimeException('Dashboard diagnostic test error');
    })->name('adminDashboard');

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get('/test/dashboard-error')
        ->assertStatus(500)
        ->assertSee(RuntimeException::class)
        ->assertSee('Dashboard diagnostic test error');
});

test('other pages keep the generic server error even when dashboard details are enabled', function () {
    config(['app.dashboard_show_errors' => true]);

    Route::get('/test/other-error', function () {
        throw new RuntimeException('Private diagnostic test error');
    })->name('test.error');

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get('/test/other-error')
        ->assertStatus(500)
        ->assertDontSee('Private diagnostic test error')
        ->assertSee('An unexpected error occurred');
});
