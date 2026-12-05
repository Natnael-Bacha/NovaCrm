<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * @implements CastsAttributes<string|null, string|null>
 */
final class EncryptedString implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::decryptString($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;
        $current = $attributes[$key] ?? null;

        if (is_string($current) && $current !== '') {
            try {
                if (Crypt::decryptString($current) === $value) {
                    return $current;
                }
            } catch (DecryptException) {
                // Existing value is not encrypted yet; it will be encrypted below.
            }
        }

        return Crypt::encryptString($value);
    }
}
