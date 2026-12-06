<?php

namespace App\Models;

use App\Database\Eloquent\ImmutableActivityBuilder;
use App\Services\ActivityLogCryptography;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Collection;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * @property int $sequence
 * @property string $previous_hash
 * @property string $entry_hash
 * @property string|null $actor_username
 * @property string|null $ip_address
 * @property string|null $reason
 * @property Collection<string, mixed> $properties
 */
class ImmutableActivity extends Activity
{
    protected $hidden = [
        'encrypted_payload',
        'search_index',
        'sequence',
        'previous_hash',
        'entry_hash',
    ];

    /** @var array<string, mixed>|null */
    private ?array $decryptedPayloadCache = null;

    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('Activity log entries are immutable.');
        }

        return $this->getConnection()->transaction(function () use ($options) {
            $cryptography = app(ActivityLogCryptography::class);
            $cryptography->prepareForInsert($this);

            $saved = parent::save($options);

            if ($saved) {
                $cryptography->advanceChain($this);
            }

            return $saved;
        });
    }

    public function delete()
    {
        throw new LogicException('Activity log entries are immutable.');
    }

    public function newEloquentBuilder($query): ImmutableActivityBuilder
    {
        return new ImmutableActivityBuilder($query);
    }

    /** @return Attribute<mixed, never> */
    protected function description(): Attribute
    {
        return Attribute::get(fn ($value) => $this->payloadValue('description', $value));
    }

    /** @return Attribute<Collection<string, mixed>, never> */
    protected function properties(): Attribute
    {
        return Attribute::get(
            fn ($value) => collect(
                $this->decodeProperties($this->payloadValue('properties', $value)),
            ),
        );
    }

    /** @return Attribute<mixed, never> */
    protected function actorUsername(): Attribute
    {
        return Attribute::get(fn ($value) => $this->payloadValue('actor_username', $value));
    }

    /** @return Attribute<mixed, never> */
    protected function ipAddress(): Attribute
    {
        return Attribute::get(fn ($value) => $this->payloadValue('ip_address', $value));
    }

    /** @return Attribute<mixed, never> */
    protected function reason(): Attribute
    {
        return Attribute::get(fn ($value) => $this->payloadValue('reason', $value));
    }

    private function payloadValue(string $key, mixed $fallback): mixed
    {
        $payload = $this->decryptedPayload();

        return array_key_exists($key, $payload) ? $payload[$key] : $fallback;
    }

    /**
     * @return array<string, mixed>
     */
    private function decryptedPayload(): array
    {
        if ($this->decryptedPayloadCache !== null) {
            return $this->decryptedPayloadCache;
        }

        $encryptedPayload = $this->getAttributes()['encrypted_payload'] ?? null;

        if (! is_string($encryptedPayload) || $encryptedPayload === '') {
            return [];
        }

        return $this->decryptedPayloadCache = app(ActivityLogCryptography::class)
            ->decryptPayload($encryptedPayload);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeProperties(mixed $value): array
    {
        if ($value instanceof Collection) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $properties = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

            return is_array($properties) ? $properties : [];
        }

        return [];
    }
}
