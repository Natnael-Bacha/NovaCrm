<?php

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('detects leads inactive for at least one year', function () {
    $inactive = Lead::create([
        'full_name' => 'Inactive Lead',
        'email' => 'inactive.lead@example.com',
        'phone' => '0912345001',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    DB::table('leads')->where('id', $inactive->id)->update([
        'updated_at' => now()->subYear()->subDay(),
    ]);

    $recent = Lead::create([
        'full_name' => 'Recent Lead',
        'email' => 'recent.lead@example.com',
        'phone' => '0912345002',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    DB::table('leads')->where('id', $recent->id)->update([
        'updated_at' => now()->subMonths(2),
    ]);

    $inactive->refresh();
    $recent->refresh();

    expect($inactive->isInactiveForOneYear())->toBeTrue()
        ->and($inactive->is_inactive)->toBeTrue()
        ->and($recent->isInactiveForOneYear())->toBeFalse()
        ->and($recent->is_inactive)->toBeFalse();
});

it('shows the inactive removal affordance only for leads inactive at least one year', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $lead = Lead::create([
        'full_name' => 'Stale Lead',
        'email' => 'stale.lead@example.com',
        'phone' => '0912345003',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    DB::table('leads')->where('id', $lead->id)->update([
        'updated_at' => now()->subYear()->subDay(),
    ]);

    $this->actingAs($admin)
        ->get(route('leads'))
        ->assertOk()
        ->assertSee('Inactive 1+ year')
        ->assertSee('Remove inactive')
        ->assertSee('"is_inactive":true', false);

    DB::table('leads')->where('id', $lead->id)->update([
        'updated_at' => now()->subMonths(2),
    ]);

    $this->actingAs($admin)
        ->get(route('leads'))
        ->assertOk()
        ->assertSee('"is_inactive":false', false);
});

it('only removes leads inactive for at least one year as an admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supervisor = User::factory()->create(['role' => 'supervisor']);

    $inactive = Lead::create([
        'full_name' => 'Inactive Lead',
        'email' => 'inactive.lead@example.com',
        'phone' => '0912345004',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    DB::table('leads')->where('id', $inactive->id)->update([
        'updated_at' => now()->subYear()->subDay(),
    ]);

    $active = Lead::create([
        'full_name' => 'Active Lead',
        'email' => 'active.lead@example.com',
        'phone' => '0912345005',
        'lead_source' => 'website',
        'lead_type' => 'buyer',
        'current_stage' => 'new',
    ]);

    $this->actingAs($admin)
        ->delete(route('deleteInactiveLead', $inactive))
        ->assertSessionHasErrors('current_password');

    expect($inactive->fresh())->not->toBeNull();

    $this->actingAs($admin)
        ->delete(route('deleteInactiveLead', $active), ['current_password' => 'password'])
        ->assertSessionHas('error');

    expect($active->fresh())->not->toBeNull();

    $this->actingAs($supervisor)
        ->delete(route('deleteInactiveLead', $inactive), ['current_password' => 'password'])
        ->assertForbidden();

    expect($inactive->fresh())->not->toBeNull();

    $this->actingAs($admin)
        ->delete(route('deleteInactiveLead', $inactive), ['current_password' => 'password'])
        ->assertRedirect();

    expect($inactive->fresh())->toBeNull();
});
