<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    config()->set('services.recaptcha.site_key', 'test-site-key');
    config()->set('services.recaptcha.secret_key', 'test-secret-key');
});

function createUserPayload(array $overrides = []): array
{
    return array_merge([
        'full_name' => 'New Team Member',
        'email' => 'new-member@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'collector',
        'monthly_target' => 0,
    ], $overrides);
}

test('admin team form renders the recaptcha widget', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('g-recaptcha', false)
        ->assertSee('test-site-key');
});

test('user creation verifies the recaptcha response', function () {
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
    ]);

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), createUserPayload([
            'g-recaptcha-response' => 'valid-token',
        ]))
        ->assertRedirect();

    expect(User::query()->where('email', 'new-member@example.com')->exists())->toBeTrue();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'valid-token';
    });
});

test('user creation requires a recaptcha response', function () {
    Http::fake();

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), createUserPayload())
        ->assertSessionHasErrors('g-recaptcha-response');

    expect(User::query()->where('email', 'new-member@example.com')->exists())->toBeFalse();
});

test('user creation fails when recaptcha verification fails', function () {
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false]),
    ]);

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post(route('createUser'), createUserPayload([
            'g-recaptcha-response' => 'invalid-token',
        ]))
        ->assertSessionHasErrors('g-recaptcha-response');

    expect(User::query()->where('email', 'new-member@example.com')->exists())->toBeFalse();
});
