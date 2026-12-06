<?php

namespace App\Services;

use App\Models\ImmutableActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

final class ActivityLogCryptography
{
    private const ZERO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function encryptPayload(array $payload): string
    {
        return Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array<string, mixed>
     */
    public function decryptPayload(?string $encryptedPayload): array
    {
        if ($encryptedPayload === null || $encryptedPayload === '') {
            return [];
        }

        $payload = json_decode(Crypt::decryptString($encryptedPayload), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new RuntimeException('The encrypted activity log payload is invalid.');
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function searchIndex(array $payload): string
    {
        $values = [];
        $this->collectSearchableValues($payload, $values);

        $hashes = [];

        foreach ($values as $value) {
            foreach ($this->tokens($value) as $token) {
                $hashes[] = hash_hmac('sha256', $token, $this->integrityKey());
            }
        }

        $hashes = array_values(array_unique($hashes));
        sort($hashes);

        return json_encode($hashes, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    public function searchHashes(string $query): array
    {
        return array_values(array_unique(array_map(
            fn (string $token): string => hash_hmac('sha256', $token, $this->integrityKey()),
            $this->tokens($query),
        )));
    }

    public function prepareForInsert(ImmutableActivity $activity): void
    {
        $payload = [
            'description' => $activity->description,
            'properties' => $activity->properties->toArray(),
            'actor_username' => $activity->actor_username,
            'ip_address' => $activity->ip_address,
            'reason' => $activity->reason,
        ];

        $activity->setAttribute('created_at', $activity->created_at ?? now());
        $activity->setAttribute('updated_at', $activity->updated_at ?? $activity->created_at);
        $activity->setAttribute('encrypted_payload', $this->encryptPayload($payload));
        $activity->setAttribute('search_index', $this->searchIndex($payload));
        $activity->setAttribute('description', 'Encrypted audit payload');
        $activity->setAttribute('properties', []);
        $activity->setAttribute('actor_username', null);
        $activity->setAttribute('ip_address', null);
        $activity->setAttribute('reason', null);

        $connection = DB::connection($activity->getConnectionName());
        $state = $connection->table('audit_log_chain_state')
            ->where('id', 1)
            ->lockForUpdate()
            ->first();

        if ($state === null) {
            throw new RuntimeException('The activity log integrity state has not been initialized.');
        }

        $retentionId = $connection->table('audit_log_retention_state')
            ->where('id', 1)
            ->value('retained_through_id');
        $lastId = max(
            (int) $connection->table(config('activitylog.table_name'))->max('id'),
            (int) $retentionId,
        );
        $state = (array) $state;
        $sequence = (int) $state['last_sequence'] + 1;
        $activity->setAttribute('id', $lastId + 1);
        $activity->setAttribute('sequence', $sequence);
        $activity->setAttribute('previous_hash', $state['head_hash']);
        $activity->setAttribute('entry_hash', $this->entryHash($activity->getAttributes()));
    }

    public function advanceChain(ImmutableActivity $activity): void
    {
        $updated = DB::connection($activity->getConnectionName())
            ->table('audit_log_chain_state')
            ->where('id', 1)
            ->where('last_sequence', (int) $activity->sequence - 1)
            ->where('head_hash', $activity->previous_hash)
            ->update([
                'last_sequence' => $activity->sequence,
                'head_hash' => $activity->entry_hash,
            ]);

        if ($updated !== 1) {
            throw new RuntimeException('The activity log integrity chain could not be advanced.');
        }
    }

    /**
     * @return array{valid: bool, entries_checked: int, sequence?: int, reason?: string}
     */
    public function verify(): array
    {
        $connection = DB::connection(config('activitylog.database_connection'));
        $tableName = config('activitylog.table_name');
        $rows = $connection->table(config('activitylog.table_name'))
            ->orderBy('sequence')
            ->cursor();
        $state = $connection->table('audit_log_chain_state')->where('id', 1)->first();
        $anchor = $connection->table('audit_log_retention_state')->where('id', 1)->first();

        if ($anchor === null) {
            return [
                'valid' => false,
                'entries_checked' => 0,
                'sequence' => 0,
                'reason' => 'retention_anchor_missing',
            ];
        }

        $entriesBeforeAnchorRemain = $connection->table($tableName)
            ->where('sequence', '<=', $anchor->retained_through_sequence)
            ->exists();

        return $this->verifyRows($rows, $state, $anchor, $entriesBeforeAnchorRemain);
    }

    /**
     * @param  iterable<array<string, mixed>|object>  $rows
     * @param  array<string, mixed>|object|null  $state
     * @param  array<string, mixed>|object|null  $anchor
     * @return array{valid: bool, entries_checked: int, sequence?: int, reason?: string}
     */
    public function verifyRows(
        iterable $rows,
        array|object|null $state,
        array|object|null $anchor = null,
        bool $entriesBeforeAnchorRemain = false,
    ): array {
        $state = $state === null ? null : (array) $state;
        $anchor = $anchor === null ? null : (array) $anchor;

        if ($entriesBeforeAnchorRemain) {
            return [
                'valid' => false,
                'entries_checked' => 0,
                'sequence' => (int) ($anchor['retained_through_sequence'] ?? 0),
                'reason' => 'entries_before_retention_anchor',
            ];
        }

        $expectedSequence = (int) ($anchor['retained_through_sequence'] ?? 0);
        $previousHash = $anchor['retained_through_hash'] ?? self::ZERO_HASH;
        $entriesChecked = 0;

        foreach ($rows as $row) {
            $values = (array) $row;
            $sequence = (int) ($values['sequence'] ?? 0);

            if ($sequence !== $expectedSequence + 1) {
                return [
                    'valid' => false,
                    'entries_checked' => $entriesChecked,
                    'sequence' => $sequence,
                    'reason' => 'sequence_gap',
                ];
            }

            if (($values['previous_hash'] ?? null) !== $previousHash) {
                return [
                    'valid' => false,
                    'entries_checked' => $entriesChecked,
                    'sequence' => $sequence,
                    'reason' => 'previous_hash_mismatch',
                ];
            }

            $entryHash = $this->entryHash($values);

            if (! is_string($values['entry_hash'] ?? null) || ! hash_equals($entryHash, $values['entry_hash'])) {
                return [
                    'valid' => false,
                    'entries_checked' => $entriesChecked,
                    'sequence' => $sequence,
                    'reason' => 'entry_hash_mismatch',
                ];
            }

            try {
                $payload = $this->decryptPayload($values['encrypted_payload'] ?? null);
            } catch (JsonException|RuntimeException) {
                return [
                    'valid' => false,
                    'entries_checked' => $entriesChecked,
                    'sequence' => $sequence,
                    'reason' => 'payload_decryption_failed',
                ];
            }

            if (! hash_equals(
                $this->searchIndex($payload),
                (string) ($values['search_index'] ?? ''),
            )) {
                return [
                    'valid' => false,
                    'entries_checked' => $entriesChecked,
                    'sequence' => $sequence,
                    'reason' => 'search_index_mismatch',
                ];
            }

            $expectedSequence = $sequence;
            $previousHash = $entryHash;
            $entriesChecked++;
        }

        if (
            $state === null
            || (int) ($state['last_sequence'] ?? 0) !== $expectedSequence
            || ! hash_equals($previousHash, (string) ($state['head_hash'] ?? ''))
        ) {
            return [
                'valid' => false,
                'entries_checked' => $entriesChecked,
                'sequence' => $expectedSequence + 1,
                'reason' => 'chain_head_mismatch',
            ];
        }

        return [
            'valid' => true,
            'entries_checked' => $entriesChecked,
        ];
    }

    /**
     * @param  array<string, mixed>|object  $row
     */
    public function entryHash(array|object $row): string
    {
        $values = (array) $row;
        $canonical = [
            'id' => $this->nullableString($values['id'] ?? null),
            'sequence' => (int) ($values['sequence'] ?? 0),
            'previous_hash' => $values['previous_hash'] ?? null,
            'log_name' => $values['log_name'] ?? null,
            'event' => $values['event'] ?? null,
            'batch_uuid' => $values['batch_uuid'] ?? null,
            'description' => $values['description'] ?? null,
            'subject_type' => $values['subject_type'] ?? null,
            'subject_id' => $this->nullableString($values['subject_id'] ?? null),
            'causer_type' => $values['causer_type'] ?? null,
            'causer_id' => $this->nullableString($values['causer_id'] ?? null),
            'actor_username' => $values['actor_username'] ?? null,
            'ip_address' => $values['ip_address'] ?? null,
            'reason' => $values['reason'] ?? null,
            'properties' => $this->normalizeJson($values['properties'] ?? null),
            'created_at' => $this->normalizeTimestamp($values['created_at'] ?? null),
            'updated_at' => $this->normalizeTimestamp($values['updated_at'] ?? null),
            'encrypted_payload' => $values['encrypted_payload'] ?? null,
            'search_index' => $this->normalizeJson($values['search_index'] ?? null),
        ];

        return hash_hmac('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $this->integrityKey());
    }

    private function integrityKey(): string
    {
        return hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'activity-log-integrity-v1');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $searchable
     */
    private function collectSearchableValues(array $values, array &$searchable): void
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                $this->collectSearchableValues($value, $searchable);
            } elseif (is_scalar($value)) {
                $searchable[] = (string) $value;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function tokens(string $value): array
    {
        $value = Str::lower(trim($value));

        if ($value === '') {
            return [];
        }

        $tokens = [$value];
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);

        if (is_array($parts)) {
            $tokens = [...$tokens, ...$parts];
        }

        return array_values(array_unique($tokens));
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private function normalizeTimestamp(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
    }

    private function normalizeJson(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            $value = $value->toArray();
        } elseif (is_string($value)) {
            $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        }

        return $this->sortJsonValue($value);
    }

    private function sortJsonValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $nested) {
            $value[$key] = $this->sortJsonValue($nested);
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
