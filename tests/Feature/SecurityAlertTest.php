<?php

use App\Models\ImmutableActivity;
use App\Models\SecurityAlert;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use App\Services\AuditLogger;
use App\Services\SecurityAlertService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

test('five failed sign-ins for one account within ten minutes alert all admins', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $secondAdmin = User::factory()->create(['role' => 'admin']);
    $audit = app(AuditLogger::class);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $audit->record(
            'authentication.failed',
            actorUsername: 'target@example.com',
        );
    }

    expect(SecurityAlert::query()->count())->toBe(0);

    $audit->record(
        'authentication.failed',
        actorUsername: 'target@example.com',
    );
    $alert = SecurityAlert::query()->sole();
    $storedMetadata = DB::table('security_alerts')->where('id', $alert->id)->value('metadata');

    expect($alert->alert_type)->toBe('repeated_failed_sign_ins')
        ->and($alert->severity)->toBe('high')
        ->and($alert->status)->toBe('open')
        ->and($alert->occurrence_count)->toBe(5)
        ->and($alert->metadata['username'])->toBe('target@example.com')
        ->and($storedMetadata)->not->toContain('target@example.com');

    $audit->record(
        'authentication.failed',
        actorUsername: 'target@example.com',
    );

    expect(SecurityAlert::query()->count())->toBe(1)
        ->and($alert->fresh()->occurrence_count)->toBe(6)
        ->and(Notification::sent($admin, SecurityAlertNotification::class)->count())->toBe(1);

    Notification::assertSentTo(
        $admin,
        SecurityAlertNotification::class,
        fn (SecurityAlertNotification $notification) => ! $notification->escalation,
    );
    Notification::assertSentTo($secondAdmin, SecurityAlertNotification::class);
});

test('critical security and service events immediately notify administrators', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $audit = app(AuditLogger::class);

    $audit->record('security.alert', ['alert_type' => 'account_locked_out']);
    $audit->record('service.failure', ['component' => 'queue.worker']);

    expect(SecurityAlert::query()->count())->toBe(2)
        ->and(SecurityAlert::query()->where('severity', 'critical')->count())->toBe(1)
        ->and(SecurityAlert::query()->where('severity', 'high')->count())->toBe(1);

    Notification::assertSentTo($admin, SecurityAlertNotification::class);

    $this->actingAs($admin)
        ->get(route('adminDashboard'))
        ->assertOk()
        ->assertSee('Active security alerts')
        ->assertSee('Account locked after repeated failed sign-ins')
        ->assertSee('Acknowledge');
});

test('failed sign-ins from one IP trigger an alert across different accounts', function () {
    Notification::fake();
    User::factory()->create(['role' => 'admin']);
    $audit = app(AuditLogger::class);

    foreach (range(1, 5) as $attempt) {
        $audit->record(
            'authentication.failed',
            actorUsername: 'unknown-'.$attempt.'@example.com',
        );
    }

    $alert = SecurityAlert::query()->sole();

    expect($alert->alert_type)->toBe('repeated_failed_sign_ins')
        ->and($alert->metadata['matching_dimension'])->toBe('source_ip')
        ->and($alert->metadata['source_ip'])->toBe(request()->ip());
});

test('admins can acknowledge and resolve alerts and acknowledgments stop reminders', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $alert = SecurityAlert::query()->create([
        'fingerprint' => str_repeat('a', 64),
        'alert_type' => 'repeated_failed_sign_ins',
        'severity' => 'high',
        'title' => 'Repeated failed sign-ins detected',
        'summary' => 'Investigate the account and source IP.',
        'metadata' => ['username' => 'target@example.com'],
        'occurrence_count' => 5,
        'status' => 'open',
        'first_seen_at' => now()->subMinutes(20),
        'last_seen_at' => now()->subMinutes(16),
        'last_notified_at' => now()->subMinutes(16),
    ]);

    expect(app(SecurityAlertService::class)->escalateUnacknowledgedAlerts())->toBe(1);
    Notification::assertSentTo(
        $admin,
        SecurityAlertNotification::class,
        fn (SecurityAlertNotification $notification) => $notification->escalation,
    );

    $this->actingAs($admin)
        ->patch(route('admin.security-alerts.acknowledge', $alert))
        ->assertRedirect(route('adminDashboard'));

    expect($alert->fresh()->status)->toBe('acknowledged')
        ->and($alert->fresh()->acknowledged_by)->toBe($admin->id)
        ->and(app(SecurityAlertService::class)->escalateUnacknowledgedAlerts())->toBe(0);

    $this->patch(route('admin.security-alerts.resolve', $alert))
        ->assertRedirect(route('adminDashboard'));

    expect($alert->fresh()->status)->toBe('resolved')
        ->and(ImmutableActivity::query()->where('event', 'security.alert.acknowledged')->exists())->toBeTrue()
        ->and(ImmutableActivity::query()->where('event', 'security.alert.resolved')->exists())->toBeTrue();
});

test('non-admin users cannot acknowledge security alerts', function () {
    $agent = User::factory()->create(['role' => 'agent']);
    $alert = SecurityAlert::query()->create([
        'fingerprint' => str_repeat('b', 64),
        'alert_type' => 'service_failure',
        'severity' => 'high',
        'title' => 'Service failure reported',
        'summary' => 'Investigate the service.',
        'metadata' => [],
        'occurrence_count' => 1,
        'status' => 'open',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);

    $this->actingAs($agent)
        ->patch(route('admin.security-alerts.acknowledge', $alert))
        ->assertForbidden();

    expect($alert->fresh()->status)->toBe('open');
});

test('resolved alert details are pruned after twelve months', function () {
    $resolvedAlert = SecurityAlert::query()->create([
        'fingerprint' => str_repeat('c', 64),
        'alert_type' => 'service_failure',
        'severity' => 'high',
        'title' => 'Service failure reported',
        'summary' => 'The service failure was mitigated.',
        'metadata' => ['source_ip' => '203.0.113.42'],
        'occurrence_count' => 1,
        'status' => 'resolved',
        'first_seen_at' => now()->subMonths(13),
        'last_seen_at' => now()->subMonths(13),
        'last_notified_at' => now()->subMonths(13),
        'resolved_at' => now()->subMonths(12)->subDay(),
    ]);

    expect(Artisan::call('audit:prune'))->toBe(0)
        ->and(SecurityAlert::query()->whereKey($resolvedAlert->id)->exists())->toBeFalse();
});
