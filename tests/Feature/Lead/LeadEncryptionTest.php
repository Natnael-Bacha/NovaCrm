<?php

use App\Models\ImmutableActivity;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

it('stores lead personally identifiable information encrypted at rest', function () {
    $lead = Lead::create([
        'full_name' => 'Encrypted Person',
        'email' => 'encrypted@example.com',
        'phone' => '0912345999',
        'budget_range' => '$100K - $200K',
        'preferred_location' => 'Downtown',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    $raw = DB::table('leads')->where('id', $lead->id)->first();

    expect($raw->full_name)->not->toBe('Encrypted Person')
        ->and($raw->email)->not->toBe('encrypted@example.com')
        ->and($raw->phone)->not->toBe('0912345999')
        ->and($raw->budget_range)->not->toBe('$100K - $200K')
        ->and($raw->preferred_location)->not->toBe('Downtown')
        ->and($raw->full_name_hash)->not->toBeNull()
        ->and($raw->email_hash)->not->toBeNull()
        ->and($raw->phone_hash)->not->toBeNull();

    $fresh = Lead::findOrFail($lead->id);

    expect($fresh->full_name)->toBe('Encrypted Person')
        ->and($fresh->email)->toBe('encrypted@example.com')
        ->and($fresh->phone)->toBe('0912345999')
        ->and($fresh->budget_range)->toBe('$100K - $200K')
        ->and($fresh->preferred_location)->toBe('Downtown');
});

it('finds leads by encrypted fields through deterministic blind indexes', function () {
    $lead = Lead::create([
        'full_name' => 'Encrypted Person',
        'email' => 'encrypted@example.com',
        'phone' => '0912345999',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    expect(Lead::byFullName('  encrypted   person ')->first()?->id)->toBe($lead->id)
        ->and(Lead::byEmail('ENCRYPTED@EXAMPLE.COM')->first()?->id)->toBe($lead->id)
        ->and(Lead::byPhone('0912 345 999')->first()?->id)->toBe($lead->id);
});

it('audits lead changes with decrypted values and ignores unchanged encrypted fields', function (): void {
    $lead = Lead::create([
        'full_name' => 'Encrypted Person',
        'email' => 'encrypted@example.com',
        'phone' => '0912345999',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    $lead->update(['current_stage' => 'contacted']);

    $stageChange = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'data.updated')
        ->where('subject_type', Lead::class)
        ->where('subject_id', $lead->id)
        ->sole();

    expect(array_keys($stageChange->getExtraProperty('changes')))->toBe(['current_stage'])
        ->and($stageChange->getExtraProperty('changes.current_stage.old'))->toBe('new')
        ->and($stageChange->getExtraProperty('changes.current_stage.new'))->toBe('contacted');

    $lead->update(['full_name' => 'Renamed Person', 'phone' => '0912345000']);

    $piiChange = ImmutableActivity::query()
        ->where('log_name', 'audit')
        ->where('event', 'data.updated')
        ->where('subject_type', Lead::class)
        ->where('subject_id', $lead->id)
        ->latest('id')
        ->firstOrFail();

    expect($piiChange->getExtraProperty('changes.full_name.old'))->toBe('Encrypted Person')
        ->and($piiChange->getExtraProperty('changes.full_name.new'))->toBe('Renamed Person')
        ->and($piiChange->getExtraProperty('changes.phone.old'))->toBe('0912345999')
        ->and($piiChange->getExtraProperty('changes.phone.new'))->toBe('0912345000');
});
