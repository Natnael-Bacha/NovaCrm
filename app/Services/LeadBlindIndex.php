<?php

namespace App\Services;

use Illuminate\Support\Str;

final class LeadBlindIndex
{
    public function name(?string $value): ?string
    {
        return $this->hash($this->normalizeName($value));
    }

    public function email(?string $value): ?string
    {
        return $this->hash($this->normalizeEmail($value));
    }

    public function phone(?string $value): ?string
    {
        return $this->hash($this->normalizePhone($value));
    }

    private function hash(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return hash_hmac('sha256', $value, $this->key());
    }

    private function key(): string
    {
        return hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'lead-blind-index-v1');
    }

    private function normalizeName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', Str::lower(trim($value)));

        return $value === '' ? null : $value;
    }

    private function normalizeEmail(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = Str::lower(trim($value));

        return $value === '' ? null : $value;
    }

    private function normalizePhone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/\D+/', '', $value);

        return $value === '' ? null : $value;
    }
}
