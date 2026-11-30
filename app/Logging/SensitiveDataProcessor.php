<?php

namespace App\Logging;

use Monolog\LogRecord;

final class SensitiveDataProcessor
{
    private const REDACTED = '[REDACTED]';

    public function __invoke(LogRecord $record): LogRecord
    {
        $message = $this->redactString($record->message);
        $context = $this->redactMixed($record->context);
        $extra = $this->redactMixed($record->extra);

        if (! is_array($context) || ! is_array($extra)) {
            return $record;
        }

        return $record->with(
            message: $message,
            context: $context,
            extra: $extra,
        );
    }

    private function redactMixed(mixed $value): mixed
    {
        if (is_array($value)) {
            $redacted = [];

            foreach ($value as $key => $item) {
                if (is_string($key) && $this->isSensitiveKey($key)) {
                    $redacted[$key] = self::REDACTED;

                    continue;
                }

                $redacted[$key] = $this->redactMixed($item);
            }

            return $redacted;
        }

        if (is_object($value)) {
            return self::REDACTED;
        }

        if (is_string($value)) {
            return $this->redactString($value);
        }

        return $value;
    }

    private function isSensitiveKey(string $key): bool
    {
        $key = strtolower($key);

        foreach (['password', 'passwd', 'pwd', 'pass', 'secret', 'token', 'otp', 'credential', 'authorization'] as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function redactString(string $value): string
    {
        $value = preg_replace(
            '/(["\']?(?:current_password|password_confirmation|password|passwd|pwd|pass|secret|token|otp)["\']?\s*(?:=>|[:,=])\s*)(["\'][^"\']*["\']|[^\s,;)]+)/i',
            '$1'.self::REDACTED,
            $value,
        ) ?? $value;

        $value = preg_replace('/\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}/', self::REDACTED, $value) ?? $value;

        return preg_replace('/\$argon2(?:id|i)\$v=\d+\$m=\d+,t=\d+,p=\d+\$[A-Za-z0-9+\/=]+/', self::REDACTED, $value) ?? $value;
    }
}
