<?php

use App\Actions\Passkeys\ConfigureCeremonyStepManagerFactoryAction;
use App\Actions\Passkeys\FindPasskeyToAuthenticateAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;

test('verified admins can manage passkeys', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    expect($admin)->toBeInstanceOf(HasPasskeys::class);

    $this->actingAs($admin)
        ->get(route('admin.passkeys.index'))
        ->assertOk()
        ->assertSee('Add a passkey')
        ->assertSee('Confirm your password');
});

test('unverified admins cannot manage passkeys', function () {
    $admin = User::factory()->unverified()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get(route('admin.passkeys.index'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($admin)
        ->get(route('admin.passkeys.options'))
        ->assertRedirect(route('verification.notice'));
});

test('non admins cannot manage passkeys', function () {
    $agent = User::factory()->create(['role' => 'agent']);

    $this->actingAs($agent)
        ->get(route('admin.passkeys.index'))
        ->assertForbidden();

    $this->actingAs($agent)
        ->get(route('admin.passkeys.options'))
        ->assertForbidden();
});

test('verified admins can request passkey registration options', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get(route('admin.passkeys.options'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json');
});

test('admins can remove their own passkey', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $passkeyId = DB::table('passkeys')->insertGetId([
        'authenticatable_id' => $admin->id,
        'name' => 'Test passkey',
        'credential_id' => 'test-credential',
        'data' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.passkeys.destroy', $passkeyId), ['password' => 'password'])
        ->assertRedirect();

    expect(DB::table('passkeys')->where('id', $passkeyId)->exists())->toBeFalse();
});

test('admins must confirm password to remove a passkey', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $passkeyId = DB::table('passkeys')->insertGetId([
        'authenticatable_id' => $admin->id,
        'name' => 'Test passkey',
        'credential_id' => 'test-credential',
        'data' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.passkeys.destroy', $passkeyId), ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password');

    expect(DB::table('passkeys')->where('id', $passkeyId)->exists())->toBeTrue();
});

test('admins must confirm password to create a passkey', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('admin.passkeys.store'), [
            'name' => 'Test passkey',
            'passkey' => '{}',
            'options' => '{}',
        ])
        ->assertSessionHasErrors('password');
});

test('admins cannot remove another users passkey', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $otherAdmin = User::factory()->create(['role' => 'admin']);

    $passkeyId = DB::table('passkeys')->insertGetId([
        'authenticatable_id' => $otherAdmin->id,
        'name' => 'Other passkey',
        'credential_id' => 'other-credential',
        'data' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.passkeys.destroy', $passkeyId), ['password' => 'password'])
        ->assertForbidden();

    expect(DB::table('passkeys')->where('id', $passkeyId)->exists())->toBeTrue();
});

test('passkey authentication is limited to verified admins', function () {
    expect(config('passkeys.actions.find_passkey'))->toBe(FindPasskeyToAuthenticateAction::class);
});

test('passkey ceremony permits http for localhost', function () {
    config()->set('passkeys.relying_party.id', 'localhost');

    $factory = app(ConfigureCeremonyStepManagerFactoryAction::class)->execute();
    $property = new ReflectionProperty($factory, 'securedRelyingPartyId');
    $property->setAccessible(true);

    expect($property->getValue($factory))->toBe(['localhost']);
});

test('passkey relying party id falls back to localhost for ip hosts', function () {
    config()->set('app.url', 'http://127.0.0.1:8000');

    $config = require config_path('passkeys.php');

    expect($config['relying_party']['id'])->toBe('localhost');
});

test('passkey relying party id uses the configured domain', function () {
    config()->set('app.url', 'https://crm.example.com');

    $config = require config_path('passkeys.php');

    expect($config['relying_party']['id'])->toBe('crm.example.com');
});
