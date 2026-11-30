<?php

use App\Logging\SensitiveDataProcessor;
use Monolog\Level;
use Monolog\LogRecord;

test('it redacts sensitive values from log records', function () {
    $processor = new SensitiveDataProcessor;

    $record = new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'test',
        level: Level::Debug,
        message: "validate('password', 'PlainTextSecret123', 'password_confirmation', 'PlainTextSecret123')",
        context: [
            'password' => 'PlainTextSecret123',
            'nested' => [
                'otp' => '123456',
                'safe' => 'ok',
            ],
            'exception' => new RuntimeException('PlainTextSecret123'),
        ],
        extra: [
            'authorization' => 'Bearer PlainTextSecret123',
        ],
    );

    $redacted = $processor($record);

    expect($redacted->message)->not->toContain('PlainTextSecret123')
        ->and($redacted->context['password'])->toBe('[REDACTED]')
        ->and($redacted->context['nested']['otp'])->toBe('[REDACTED]')
        ->and($redacted->context['nested']['safe'])->toBe('ok')
        ->and($redacted->context['exception'])->toBe('[REDACTED]')
        ->and($redacted->extra['authorization'])->toBe('[REDACTED]');
});

test('it redacts password hashes from log messages', function () {
    $processor = new SensitiveDataProcessor;
    $hash = '$2y$12$'.str_repeat('a', 53);

    $record = new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'test',
        level: Level::Debug,
        message: 'insert into users (password) values ('.$hash.')',
    );

    $redacted = $processor($record);

    expect($redacted->message)->not->toContain($hash)
        ->and($redacted->message)->toContain('[REDACTED]');
});
