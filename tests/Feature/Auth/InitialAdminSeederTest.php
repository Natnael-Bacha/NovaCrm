<?php

use App\Models\User;
use Database\Seeders\InitialAdminSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config([
        'app.initial_admin.email' => 'initial.admin@example.com',
        'app.initial_admin.password' => 'StrongPass@123',
    ]);
});

test('initial admin seeder creates an admin from configured credentials without prompting', function () {
    Notification::fake();

    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->assertExitCode(0);

    $admin = User::sole();

    expect($admin->role)->toBe('admin')
        ->and($admin->email)->toBe('initial.admin@example.com')
        ->and($admin->full_name)->toBe('System Admin')
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeFalse()
        ->and(Hash::check('StrongPass@123', $admin->password))->toBeTrue();

    Notification::assertSentTo($admin, VerifyEmail::class);
});

test('initial admin seeder does not create a second admin', function () {
    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->assertExitCode(0);

    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->assertExitCode(0);

    expect(User::where('role', 'admin')->count())->toBe(1);
});

test('initial admin seeder rejects passwords that do not meet the requirements', function () {
    config(['app.initial_admin.password' => 'weakpassword']);

    expect(fn () => $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class]))
        ->toThrow(RuntimeException::class, 'Invalid initial admin credentials');

    expect(User::where('role', 'admin')->exists())->toBeFalse();
});

test('initial admin seeder fails when required credentials are not configured', function () {
    config([
        'app.initial_admin.email' => null,
        'app.initial_admin.password' => null,
    ]);

    expect(fn () => $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class]))
        ->toThrow(RuntimeException::class, 'ADMIN_EMAIL and ADMIN_PASSWORD must be configured');

    expect(User::where('role', 'admin')->exists())->toBeFalse();
});
