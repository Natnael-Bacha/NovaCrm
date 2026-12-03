<?php

use App\Models\ImmutableActivity;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogCryptography;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Queue\WorkerStopReason;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

test('model changes are audited with actor, IP, and sensitive fields excluded', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $projectData = [
        'project_name' => 'Audit Project',
        'project_manager' => 'Morgan Manager',
        'location_address' => '100 Main Street',
        'total_floors' => 5,
        'completed_floors' => 1,
        'total_units' => 20,
        'due_date' => '2027-01-01',
    ];

    $this->actingAs($admin)
        ->post(route('createProject'), $projectData)
        ->assertRedirect();

    $project = Project::query()->where('project_name', 'Audit Project')->sole();
    $created = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'data.created')
        ->where('subject_type', Project::class)
        ->where('subject_id', $project->id)
        ->sole();
    $createdChanges = $created->getExtraProperty('changes');
    $stored = DB::table('activity_log')->where('id', $created->id)->first();

    expect($created->actor_username)->toBe($admin->email)
        ->and($created->ip_address)->toBe('127.0.0.1')
        ->and($created->created_at)->not->toBeNull()
        ->and($createdChanges['project_name'])->toBe('Audit Project')
        ->and($stored->actor_username)->toBeNull()
        ->and($stored->ip_address)->toBeNull()
        ->and($stored->description)->toBe('Encrypted audit payload')
        ->and($stored->encrypted_payload)->not->toContain($admin->email)
        ->and($stored->search_index)->not->toContain($admin->email);

    $this->get(route('admin.activity-log', ['search' => 'Audit Project']))
        ->assertOk()
        ->assertSee('Audit Project');

    $this->put(route('updateProject', $project), [
        ...$projectData,
        'project_name' => 'Updated Audit Project',
        'project_manager' => 'New Manager',
    ])->assertRedirect();

    $updated = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'data.updated')
        ->where('subject_type', Project::class)
        ->where('subject_id', $project->id)
        ->sole();
    $updatedChanges = $updated->getExtraProperty('changes');

    expect($updatedChanges['project_name']['old'])->toBe('Audit Project')
        ->and($updatedChanges['project_name']['new'])->toBe('Updated Audit Project')
        ->and($updatedChanges['project_manager']['old'])->toBe('Morgan Manager')
        ->and($updatedChanges['project_manager']['new'])->toBe('New Manager')
        ->and($updated->properties->toJson())->not->toContain('password');
});

test('authentication successes and failures are audited with usernames', function () {
    $user = User::factory()->withoutTwoFactor()->create();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect();

    $success = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'authentication.succeeded')
        ->sole();

    expect($success->actor_username)->toBe($user->email)
        ->and($success->ip_address)->toBe('127.0.0.1')
        ->and($success->created_at)->not->toBeNull();

    $this->post(route('logout'));

    $this->post(route('login'), [
        'email' => 'unknown@example.com',
        'password' => 'invalid-password',
    ]);

    $failure = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'authentication.failed')
        ->sole();

    expect($failure->actor_username)->toBe('unknown@example.com')
        ->and($failure->ip_address)->toBe('127.0.0.1')
        ->and($failure->properties->toJson())->not->toContain('invalid-password');
});

test('sensitive page visits and admin authorization are audited', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent']);

    $this->actingAs($admin)->get(route('admin.activity-log'))->assertOk();

    $access = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'resource.accessed')
        ->sole();

    expect($access->actor_username)->toBe($admin->email)
        ->and($access->getExtraProperty('route'))->toBe('admin.activity-log');

    $this->actingAs($agent)->get(route('admin.activity-log'))->assertForbidden();

    $denial = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'authorization.denied')
        ->sole();

    expect($denial->actor_username)->toBe($agent->email);
});

test('worker and long-running command lifecycle and failures are audited', function () {
    Event::dispatch(new WorkerStarting('database', 'critical', null));
    Event::dispatch(new WorkerStopping(
        status: 1,
        reason: WorkerStopReason::TimedOut,
        jobsProcessed: 4,
    ));

    $workerStart = ImmutableActivity::query()
        ->where('event', 'system.startup')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('component') === 'queue.worker');
    $workerStop = ImmutableActivity::query()
        ->where('event', 'system.shutdown')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('component') === 'queue.worker');
    $workerFailure = ImmutableActivity::query()
        ->where('event', 'service.failure')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('component') === 'queue.worker');

    expect($workerStart)->not->toBeNull()
        ->and($workerStop)->not->toBeNull()
        ->and($workerFailure)->not->toBeNull()
        ->and($workerStart->getExtraProperty('connection'))->toBe('database')
        ->and($workerStart->getExtraProperty('queue'))->toBe('critical')
        ->and($workerStop->getExtraProperty('jobs_processed'))->toBe(4)
        ->and($workerFailure->getExtraProperty('reason'))->toBe('timed_out');

    $job = Mockery::mock(QueueJob::class);
    $job->shouldReceive('getJobId')->andReturn('job-42');
    $job->shouldReceive('attempts')->andReturn(3);
    Event::dispatch(new JobFailed('database', $job, new RuntimeException('job payload must not be logged')));

    $jobFailure = ImmutableActivity::query()
        ->where('event', 'service.failure')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('component') === 'queue.job');

    expect($jobFailure)->not->toBeNull()
        ->and($jobFailure->getExtraProperty('job_id'))->toBe('job-42')
        ->and($jobFailure->getExtraProperty('attempts'))->toBe(3)
        ->and($jobFailure->properties->toJson())->not->toContain('job payload must not be logged');

    $input = new ArrayInput([]);
    $output = new NullOutput;
    Event::dispatch(new CommandStarting('schedule:work', $input, $output));
    Event::dispatch(new CommandFinished('schedule:work', $input, $output, 2));

    $commandStart = ImmutableActivity::query()
        ->where('event', 'system.startup')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('command') === 'schedule:work');
    $commandStop = ImmutableActivity::query()
        ->where('event', 'system.shutdown')
        ->get()
        ->first(fn ($entry) => $entry->getExtraProperty('command') === 'schedule:work');
    $commandFailures = ImmutableActivity::query()
        ->where('event', 'service.failure')
        ->get();

    expect($commandStart)->not->toBeNull()
        ->and($commandStop)->not->toBeNull()
        ->and($commandStart->getExtraProperty('component'))->toBe('artisan')
        ->and($commandStop->getExtraProperty('exit_code'))->toBe(2)
        ->and($commandFailures->contains(fn ($entry) => $entry->getExtraProperty('command') === 'schedule:work'))->toBeTrue();
});

test('reported service failures are logged without exception messages', function () {
    report(new RuntimeException('private connection string must not be logged'));

    $failure = ImmutableActivity::query()
        ->where('event', 'service.failure')
        ->sole();

    expect($failure->getExtraProperty('status_code'))->toBe(500)
        ->and($failure->properties->toJson())
        ->not->toContain('private connection string must not be logged');
});

test('activity rows are encrypted, immutable before expiry, and their hash chain is verifiable', function () {
    $activity = activity('audit')
        ->event('security.test')
        ->withProperties(['detail' => 'private account detail'])
        ->log('private action description');

    $stored = DB::table('activity_log')->where('id', $activity->id)->first();

    expect($stored->description)->toBe('Encrypted audit payload')
        ->and($stored->properties)->toBe('[]')
        ->and($stored->encrypted_payload)->not->toContain('private account detail')
        ->and($stored->encrypted_payload)->not->toContain('private action description')
        ->and($activity->description)->toBe('private action description')
        ->and($activity->getExtraProperty('detail'))->toBe('private account detail');

    $nextActivity = activity('audit')->event('security.test.next')->log('next action');
    $nextStored = DB::table('activity_log')->where('id', $nextActivity->id)->first();

    expect($nextStored->sequence)->toBe($stored->sequence + 1)
        ->and($nextStored->previous_hash)->toBe($stored->entry_hash);

    expect(Artisan::call('audit:verify'))->toBe(0);

    $rows = DB::table('activity_log')->orderBy('sequence')->get()->all();
    $state = DB::table('audit_log_chain_state')->where('id', 1)->first();
    $tamperedRow = (array) $rows[0];
    $tamperedRow['id']++;
    $rows[0] = (object) $tamperedRow;

    $verification = app(ActivityLogCryptography::class)->verifyRows($rows, $state);

    expect($verification['valid'])->toBeFalse()
        ->and($verification['reason'])->toBe('entry_hash_mismatch')
        ->and(fn () => DB::table('activity_log')->where('id', $activity->id)->update([
            'description' => 'tampered',
        ]))->toThrow(Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('activity_log')->where('id', $activity->id)->delete())
        ->toThrow(Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('audit_log_chain_state')->where('id', 1)->update([
            'last_sequence' => 0,
            'head_hash' => str_repeat('0', 64),
        ]))->toThrow(Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('audit_log_chain_state')->where('id', 1)->delete())
        ->toThrow(Illuminate\Database\QueryException::class);
});

test('audit logs are pruned after twelve months and the retained chain stays verifiable', function () {
    $cutoff = now()->subMonths(12);

    $expired = activity('audit')
        ->event('audit.retention.expired')
        ->tap(fn ($activity) => $activity->created_at = $cutoff->subSecond())
        ->log('Expired audit entry');
    $boundary = activity('audit')
        ->event('audit.retention.boundary')
        ->tap(fn ($activity) => $activity->created_at = $cutoff->addDay())
        ->log('Boundary audit entry');

    expect(Artisan::call('audit:prune'))->toBe(0)
        ->and(ImmutableActivity::query()->whereKey($expired->id)->exists())->toBeFalse()
        ->and(ImmutableActivity::query()->whereKey($boundary->id)->exists())->toBeTrue()
        ->and((int) DB::table('audit_log_retention_state')->value('retained_through_sequence'))->toBe($expired->sequence)
        ->and(app(ActivityLogCryptography::class)->verify()['valid'])->toBeTrue();
});

test('new audit entries do not reuse IDs after all expired entries are pruned', function () {
    $expired = activity('audit')
        ->event('audit.retention.last_expired')
        ->tap(fn ($activity) => $activity->created_at = now()->subMonths(12)->subSecond())
        ->log('Expired audit entry');

    expect(Artisan::call('audit:prune'))->toBe(0);

    $newEntry = activity('audit')
        ->event('audit.retention.new')
        ->log('New audit entry');

    expect($newEntry->id)->toBeGreaterThan($expired->id)
        ->and($newEntry->sequence)->toBe($expired->sequence + 1)
        ->and(app(ActivityLogCryptography::class)->verify()['valid'])->toBeTrue();
});

test('activity integrity is maintained when model events are faked', function () {
    Event::fake();

    activity('audit')
        ->event('audit.test.events_faked')
        ->log('Audit recorded');

    $activity = ImmutableActivity::query()
        ->where('event', 'audit.test.events_faked')
        ->sole();

    expect($activity->sequence)->toBeGreaterThan(0)
        ->and(app(ActivityLogCryptography::class)->verify()['valid'])->toBeTrue();
});

test('a failed two-factor challenge generates a security alert', function () {
    $user = User::factory()->create();

    Event::dispatch(new TwoFactorAuthenticationFailed($user));

    $alert = ImmutableActivity::query()
        ->where('event', 'security.alert')
        ->sole();

    expect($alert->actor_username)->toBe($user->email)
        ->and($alert->getExtraProperty('alert_type'))->toBe('two_factor_authentication_failed');
});
