<?php

use App\Models\ImmutableActivity;
use App\Models\User;
use App\Services\ActivityLogCryptography;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('team registrations and removals are recorded with their reason', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), [
            'full_name' => 'New Team Member',
            'email' => 'new-member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'collector',
            'monthly_target' => 0,
        ])
        ->assertRedirect();

    $teamMember = User::query()->where('email', 'new-member@example.com')->sole();
    $registration = ImmutableActivity::query()->inLog('role_changes')->sole();
    $accountAudit = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'data.created')
        ->where('subject_type', User::class)
        ->where('subject_id', $teamMember->id)
        ->sole();

    expect($registration->reason)->toBe('registration')
        ->and($registration->getExtraProperty('role'))->toBe('collector')
        ->and($registration->ip_address)->toBe('127.0.0.1')
        ->and($registration->causer->is($admin))->toBeTrue()
        ->and($registration->subject->is($teamMember))->toBeTrue()
        ->and($accountAudit->actor_username)->toBe($admin->email)
        ->and($accountAudit->ip_address)->toBe('127.0.0.1')
        ->and($accountAudit->properties->toJson())->not->toContain('password');

    $this->put(route('deleteUser', $teamMember))
        ->assertSessionHasErrors('current_password');

    expect($teamMember->fresh())->not->toBeNull();

    $this->put(route('deleteUser', $teamMember), [
        'current_password' => 'wrong-password',
    ])->assertSessionHasErrors('current_password');

    expect($teamMember->fresh())->not->toBeNull();

    $this->put(route('deleteUser', $teamMember), [
        'current_password' => 'password',
    ])
        ->assertRedirect();

    $removal = ImmutableActivity::query()
        ->inLog('role_changes')
        ->latest('id')
        ->firstOrFail();

    expect($removal->reason)->toBe('removal')
        ->and($removal->causer->is($admin))->toBeTrue()
        ->and($removal->subject)->toBeNull()
        ->and($removal->getExtraProperty('full_name'))->toBe('New Team Member');

    $this->get(route('admin.activity-log'))
        ->assertOk()
        ->assertSee('Audit Log')
        ->assertSee('Action performed')
        ->assertSee('Team member registered')
        ->assertSee('Team member removed')
        ->assertSee('IP address')
        ->assertSee('127.0.0.1')
        ->assertSee('collector')
        ->assertSee('New Team Member');
});

test('team activity can be filtered by an inclusive date range', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);

    foreach ([
        ['name' => 'Before range', 'date' => '2026-11-01 10:00:00'],
        ['name' => 'In range', 'date' => '2026-11-05 10:00:00'],
        ['name' => 'After range', 'date' => '2026-11-10 10:00:00'],
    ] as $entry) {
        activity('role_changes')
            ->withProperties(['full_name' => $entry['name']])
            ->tap(fn ($activity) => $activity->reason = 'registration')
            ->createdAt(Carbon::parse($entry['date']))
            ->log('Team member registered');
    }

    $this->get(route('admin.activity-log', [
        'from_date' => '2026-11-05',
        'to_date' => '2026-11-05',
    ]))
        ->assertOk()
        ->assertSee('In range')
        ->assertDontSee('Before range')
        ->assertDontSee('After range')
        ->assertSee('value="2026-11-05"', false);

    $this->get(route('admin.activity-log', [
        'from_date' => '2026-11-10',
        'to_date' => '2026-11-05',
    ]))->assertSessionHasErrors('to_date');
});

test('team activity search matches member details and IP address', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);

    foreach ([
        ['name' => 'Searchable Member', 'email' => 'searchable@example.com', 'ip' => '198.51.100.10'],
        ['name' => 'Other Member', 'email' => 'other@example.com', 'ip' => '203.0.113.20'],
    ] as $entry) {
        activity('role_changes')
            ->withProperties([
                'full_name' => $entry['name'],
                'email' => $entry['email'],
                'role' => 'collector',
            ])
            ->tap(function ($activity) use ($entry) {
                $activity->reason = 'registration';
                $activity->ip_address = $entry['ip'];
            })
            ->log('Team member registered');
    }

    $otherMemberAudit = ImmutableActivity::query()
        ->inLog('role_changes')
        ->get()
        ->first(fn ($activity) => $activity->getExtraProperty('email') === 'other@example.com');
    $otherMemberStored = DB::table('activity_log')->where('id', $otherMemberAudit->id)->first();
    $ipSearchHashes = app(ActivityLogCryptography::class)->searchHashes('203.0.113.20');

    expect($otherMemberAudit->ip_address)->toBe('203.0.113.20')
        ->and(collect($ipSearchHashes)->contains(fn ($hash) => str_contains($otherMemberStored->search_index, $hash)))
        ->toBeTrue();

    $this->get(route('admin.activity-log', ['search' => 'searchable@example.com']))
        ->assertOk()
        ->assertSee('Searchable Member')
        ->assertDontSee('Other Member')
        ->assertSee('198.51.100.10')
        ->assertSee('value="searchable@example.com"', false);

    $this->get(route('admin.activity-log', ['search' => '203.0.113.20']))
        ->assertOk()
        ->assertSee('Other Member')
        ->assertDontSee('Searchable Member');
});
