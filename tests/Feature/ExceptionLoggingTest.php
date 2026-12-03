<?php

use App\Logging\ExceptionLogger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

test('detailed server errors are logged internally', function () {
    Log::spy();

    $exception = new RuntimeException('database connection failed');

    app(ExceptionLogger::class)->report($exception, 500);

    Log::shouldHaveReceived('error')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Unhandled exception'
                && $context['status'] === 500
                && $context['exception']['class'] === RuntimeException::class
                && $context['exception']['message'] === 'database connection failed'
                && $context['exception']['file'] === __FILE__
                && is_array($context['exception']['trace']);
        });
});

test('unhandled exceptions return a generic response while logging details', function () {
    Log::spy();

    Route::get('/__test/unhandled', fn () => throw new RuntimeException('sensitive internal detail'));

    $this->get('/__test/unhandled')
        ->assertStatus(500)
        ->assertDontSee('sensitive internal detail');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Unhandled exception'
            && $context['exception']['message'] === 'sensitive internal detail');
});
