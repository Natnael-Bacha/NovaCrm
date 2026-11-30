<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

final class NotBreachedPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (! $this->enabled()) {
            return;
        }

        $hash = strtoupper(sha1($value));
        $prefix = substr($hash, 0, 5);
        $suffix = substr($hash, 5);

        try {
            $response = Http::withHeaders(['Add-Padding' => 'true'])
                ->timeout($this->timeout())
                ->get('https://api.pwnedpasswords.com/range/'.$prefix);
        } catch (Throwable) {
            return;
        }

        if (! $response->successful()) {
            return;
        }

        foreach (explode("\n", $response->body()) as $line) {
            [$candidate, $count] = array_pad(explode(':', trim($line), 2), 2, '');

            if (hash_equals($suffix, $candidate) && (int) $count > $this->threshold()) {
                $fail('This password has appeared in a data leak. Please choose a different password.');

                return;
            }
        }
    }

    private function enabled(): bool
    {
        $enabled = config('services.hibp.enabled');

        return blank($enabled) ? app()->isProduction() : (bool) $enabled;
    }

    private function threshold(): int
    {
        return max(0, (int) config('services.hibp.threshold', 0));
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.hibp.timeout', 5));
    }
}
