<?php

use App\Models\User;
use Database\Seeders\InitialAdminSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('initial admin seeder prompts for credentials and creates an admin that must change its password', function () {
    Notification::fake();

    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->expectsQuestion('Initial admin email address', 'initial.admin@example.com')
        ->expectsQuestion('Initial admin password', 'StrongPass@123')
        ->expectsQuestion('Confirm initial admin password', 'StrongPass@123')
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
        ->expectsQuestion('Initial admin email address', 'initial.admin@example.com')
        ->expectsQuestion('Initial admin password', 'StrongPass@123')
        ->expectsQuestion('Confirm initial admin password', 'StrongPass@123')
        ->assertExitCode(0);

    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->assertExitCode(0);

    expect(User::where('role', 'admin')->count())->toBe(1);
});

test('initial admin seeder rejects passwords that do not meet the requirements', function () {
    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->expectsQuestion('Initial admin email address', 'initial.admin@example.com')
        ->expectsQuestion('Initial admin password', 'weakpassword')
        ->expectsQuestion('Confirm initial admin password', 'weakpassword')
        ->assertExitCode(0);

    expect(User::where('role', 'admin')->exists())->toBeFalse();
});

test('initial admin seeder rejects mismatched password confirmations', function () {
    $this->artisan('db:seed', ['--class' => InitialAdminSeeder::class])
        ->expectsQuestion('Initial admin email address', 'initial.admin@example.com')
        ->expectsQuestion('Initial admin password', 'StrongPass@123')
        ->expectsQuestion('Confirm initial admin password', 'DifferentPass@123')
        ->assertExitCode(0);

    expect(User::where('role', 'admin')->exists())->toBeFalse();
});
