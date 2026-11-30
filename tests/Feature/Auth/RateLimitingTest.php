<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    Cache::flush();
    Notification::fake();
});

test('login is limited to five attempts per minute', function () {
    $user = User::factory()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(302);
    }

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(429)->assertHeader('Retry-After');
});

test('password reset link requests are limited to three attempts per day', function () {
    $user = User::factory()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->post(route('password.email'), [
            'email' => $user->email,
        ])->assertStatus(302);
    }

    $this->post(route('password.email'), [
        'email' => $user->email,
    ])->assertStatus(429)->assertHeader('Retry-After');
});

test('password reset submissions are limited to three attempts per day', function () {
    $user = User::factory()->create(['role' => 'admin']);

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->post(route('password.update'), [
            'token' => Str::random(64),
            'email' => $user->email,
            'otp' => '123456',
            'password' => 'Tr0ub4dor&3Strong!',
            'password_confirmation' => 'Tr0ub4dor&3Strong!',
        ])->assertStatus(302);
    }

    $this->post(route('password.update'), [
        'token' => Str::random(64),
        'email' => $user->email,
        'otp' => '123456',
        'password' => 'Tr0ub4dor&3Strong!',
        'password_confirmation' => 'Tr0ub4dor&3Strong!',
    ])->assertStatus(429)->assertHeader('Retry-After');
});
