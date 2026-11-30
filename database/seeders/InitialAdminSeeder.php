<?php

namespace Database\Seeders;

use App\Models\User;
use App\Rules\NotBreachedPassword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class InitialAdminSeeder extends Seeder
{
    /**
     * Create the first admin account, prompting for its credentials on the console.
     */
    public function run(): void
    {
        if (User::where('role', 'admin')->exists()) {
            $this->command?->warn('An admin already exists. Skipping initial admin creation.');

            return;
        }

        if ($this->command === null) {
            throw new RuntimeException('InitialAdminSeeder must be run from the console.');
        }

        $this->command->info('Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol. Avoid names, dates, and passwords used elsewhere. New passwords are checked against Have I Been Pwned.');

        $email = $this->command->ask('Initial admin email address');
        $password = $this->command->secret('Initial admin password');
        $passwordConfirmation = $this->command->secret('Confirm initial admin password');

        if ($password !== $passwordConfirmation) {
            $this->command->error('The password confirmation does not match.');

            return;
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => [
                    'required',
                    'string',
                    Password::min(12)->mixedCase()->numbers()->symbols(),
                    new NotBreachedPassword,
                ],
            ],
        );

        if ($validator->fails()) {
            $this->command->error(
                'Invalid initial admin credentials: '.implode(' ', $validator->errors()->all())
            );

            return;
        }

        $admin = User::create([
            'full_name' => 'System Admin',
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
            'must_change_password' => true,
        ]);

        $admin->sendEmailVerificationNotification();

        $this->command->info('Initial admin created. A verification email has been sent. The password must be changed on first login.');
    }
}
