<?php

use App\Services\ActivityLogCryptography;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ZERO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function up(): void
    {
        $connectionName = config('activitylog.database_connection');
        $tableName = (string) config('activitylog.table_name');
        $connection = DB::connection($connectionName);

        $this->assertIdentifier($tableName);

        Schema::connection($connectionName)->table($tableName, function (Blueprint $table): void {
            $table->dropIndex(['actor_username']);
            $table->longText('encrypted_payload')->nullable();
            $table->longText('search_index')->nullable();
            $table->unsignedBigInteger('sequence')->nullable();
            $table->char('previous_hash', 64)->nullable();
            $table->char('entry_hash', 64)->nullable();
            $table->unique('sequence', 'audit_activity_log_sequence_unique');
        });

        Schema::connection($connectionName)->create('audit_log_chain_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_sequence');
            $table->char('head_hash', 64);
        });

        $connection->table('audit_log_chain_state')->insert([
            'id' => 1,
            'last_sequence' => 0,
            'head_hash' => self::ZERO_HASH,
        ]);

        $cryptography = app(ActivityLogCryptography::class);
        $sequence = 0;
        $previousHash = self::ZERO_HASH;

        $connection->table($tableName)
            ->orderBy('id')
            ->chunkById(100, function ($entries) use ($connection, $tableName, $cryptography, &$sequence, &$previousHash): void {
                foreach ($entries as $entry) {
                    $properties = is_string($entry->properties)
                        ? json_decode($entry->properties, true, 512, JSON_THROW_ON_ERROR)
                        : (array) $entry->properties;

                    $payload = [
                        'description' => $entry->description,
                        'properties' => is_array($properties) ? $properties : [],
                        'actor_username' => $entry->actor_username,
                        'ip_address' => $entry->ip_address,
                        'reason' => $entry->reason,
                    ];

                    $sequence++;
                    $updates = [
                        'description' => 'Encrypted audit payload',
                        'properties' => json_encode([], JSON_THROW_ON_ERROR),
                        'actor_username' => null,
                        'ip_address' => null,
                        'reason' => null,
                        'encrypted_payload' => $cryptography->encryptPayload($payload),
                        'search_index' => $cryptography->searchIndex($payload),
                        'sequence' => $sequence,
                        'previous_hash' => $previousHash,
                    ];
                    $entryValues = array_merge((array) $entry, $updates);
                    $entryHash = $cryptography->entryHash($entryValues);
                    $updates['entry_hash'] = $entryHash;

                    $connection->table($tableName)
                        ->where('id', $entry->id)
                        ->update($updates);

                    $previousHash = $entryHash;
                }
            });

        $connection->table('audit_log_chain_state')
            ->where('id', 1)
            ->update([
                'last_sequence' => $sequence,
                'head_hash' => $previousHash,
            ]);

        $this->createTriggers($connection, $tableName);
    }

    public function down(): void
    {
        $connectionName = config('activitylog.database_connection');
        $tableName = (string) config('activitylog.table_name');
        $connection = DB::connection($connectionName);

        $this->assertIdentifier($tableName);
        $this->dropTriggers($connection, $tableName);

        $cryptography = app(ActivityLogCryptography::class);

        $connection->table($tableName)
            ->whereNotNull('encrypted_payload')
            ->orderBy('id')
            ->chunkById(100, function ($entries) use ($connection, $tableName, $cryptography): void {
                foreach ($entries as $entry) {
                    $payload = $cryptography->decryptPayload($entry->encrypted_payload);
                    $connection->table($tableName)
                        ->where('id', $entry->id)
                        ->update([
                            'description' => $payload['description'] ?? 'Activity recorded',
                            'properties' => json_encode($payload['properties'] ?? [], JSON_THROW_ON_ERROR),
                            'actor_username' => $payload['actor_username'] ?? null,
                            'ip_address' => $payload['ip_address'] ?? null,
                            'reason' => $payload['reason'] ?? null,
                        ]);
                }
            });

        Schema::connection($connectionName)->dropIfExists('audit_log_chain_state');
        Schema::connection($connectionName)->table($tableName, function (Blueprint $table): void {
            $table->dropUnique('audit_activity_log_sequence_unique');
            $table->dropColumn([
                'encrypted_payload',
                'search_index',
                'sequence',
                'previous_hash',
                'entry_hash',
            ]);
            $table->index('actor_username');
        });
    }

    private function createTriggers(Connection $connection, string $tableName): void
    {
        $driver = $connection->getDriverName();
        $table = $this->quoteIdentifier($tableName, $driver);

        if ($driver === 'mysql') {
            $connection->unprepared("CREATE TRIGGER `audit_activity_log_insert_guard` BEFORE INSERT ON {$table} FOR EACH ROW
                BEGIN
                    DECLARE current_sequence BIGINT;
                    DECLARE current_hash CHAR(64);
                    SELECT last_sequence, head_hash INTO current_sequence, current_hash
                    FROM audit_log_chain_state WHERE id = 1;
                    IF NEW.sequence IS NULL OR NEW.previous_hash IS NULL OR NEW.entry_hash IS NULL
                        OR NEW.encrypted_payload IS NULL OR NEW.search_index IS NULL
                        OR NEW.sequence <> current_sequence + 1 OR BINARY NEW.previous_hash <> BINARY current_hash THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log entry is missing valid integrity data';
                    END IF;
                END");
            $connection->unprepared("CREATE TRIGGER `audit_activity_log_no_update` BEFORE UPDATE ON {$table} FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log entries are append-only'");
            $connection->unprepared("CREATE TRIGGER `audit_activity_log_no_delete` BEFORE DELETE ON {$table} FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log entries are append-only'");
            $connection->unprepared("CREATE TRIGGER `audit_log_chain_state_update_guard` BEFORE UPDATE ON `audit_log_chain_state` FOR EACH ROW
                BEGIN
                    DECLARE matching_entries INT;
                    SELECT COUNT(*) INTO matching_entries FROM {$table}
                    WHERE sequence = NEW.last_sequence
                        AND BINARY entry_hash = BINARY NEW.head_hash
                        AND BINARY previous_hash = BINARY OLD.head_hash;
                    IF NEW.id <> OLD.id OR NEW.last_sequence <> OLD.last_sequence + 1 OR matching_entries <> 1 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log chain state can only advance with a valid entry';
                    END IF;
                END");
            $connection->unprepared("CREATE TRIGGER `audit_log_chain_state_no_delete` BEFORE DELETE ON `audit_log_chain_state` FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log chain state is append-only'");

            return;
        }

        if ($driver === 'sqlite') {
            $connection->unprepared("CREATE TRIGGER audit_activity_log_insert_guard BEFORE INSERT ON {$table}
                WHEN NEW.sequence IS NULL OR NEW.previous_hash IS NULL OR NEW.entry_hash IS NULL
                    OR NEW.encrypted_payload IS NULL OR NEW.search_index IS NULL
                    OR NOT EXISTS (
                        SELECT 1 FROM audit_log_chain_state
                        WHERE id = 1 AND NEW.sequence = last_sequence + 1 AND NEW.previous_hash = head_hash
                    )
                BEGIN SELECT RAISE(ABORT, 'Activity log entry is missing valid integrity data'); END");
            $connection->unprepared("CREATE TRIGGER audit_activity_log_no_update BEFORE UPDATE ON {$table}
                BEGIN SELECT RAISE(ABORT, 'Activity log entries are append-only'); END");
            $connection->unprepared("CREATE TRIGGER audit_activity_log_no_delete BEFORE DELETE ON {$table}
                BEGIN SELECT RAISE(ABORT, 'Activity log entries are append-only'); END");
            $connection->unprepared("CREATE TRIGGER audit_log_chain_state_update_guard BEFORE UPDATE ON audit_log_chain_state
                WHEN NEW.id <> OLD.id OR NEW.last_sequence <> OLD.last_sequence + 1
                    OR NOT EXISTS (
                        SELECT 1 FROM {$table}
                        WHERE sequence = NEW.last_sequence
                            AND entry_hash = NEW.head_hash
                            AND previous_hash = OLD.head_hash
                    )
                BEGIN SELECT RAISE(ABORT, 'Activity log chain state can only advance with a valid entry'); END");
            $connection->unprepared("CREATE TRIGGER audit_log_chain_state_no_delete BEFORE DELETE ON audit_log_chain_state
                BEGIN SELECT RAISE(ABORT, 'Activity log chain state is append-only'); END");

            return;
        }

        if ($driver === 'pgsql') {
            $connection->unprepared("CREATE FUNCTION audit_activity_log_guard() RETURNS trigger AS $$
                DECLARE current_sequence BIGINT;
                DECLARE current_hash CHAR(64);
                BEGIN
                    IF TG_OP = 'UPDATE' OR TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Activity log entries are append-only';
                    END IF;
                    SELECT last_sequence, head_hash INTO current_sequence, current_hash
                    FROM audit_log_chain_state WHERE id = 1;
                    IF NEW.sequence IS NULL OR NEW.previous_hash IS NULL OR NEW.entry_hash IS NULL
                        OR NEW.encrypted_payload IS NULL OR NEW.search_index IS NULL
                        OR NEW.sequence <> current_sequence + 1 OR NEW.previous_hash <> current_hash THEN
                        RAISE EXCEPTION 'Activity log entry is missing valid integrity data';
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql");
            $connection->unprepared("CREATE TRIGGER audit_activity_log_guard BEFORE INSERT OR UPDATE OR DELETE ON {$table}
                FOR EACH ROW EXECUTE FUNCTION audit_activity_log_guard()");
            $connection->unprepared("CREATE FUNCTION audit_log_chain_state_guard() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Activity log chain state is append-only';
                    END IF;
                    IF NEW.id <> OLD.id OR NEW.last_sequence <> OLD.last_sequence + 1
                        OR NOT EXISTS (
                            SELECT 1 FROM {$table}
                            WHERE sequence = NEW.last_sequence
                                AND entry_hash = NEW.head_hash
                                AND previous_hash = OLD.head_hash
                        ) THEN
                        RAISE EXCEPTION 'Activity log chain state can only advance with a valid entry';
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql");
            $connection->unprepared('CREATE TRIGGER audit_log_chain_state_guard BEFORE UPDATE OR DELETE ON audit_log_chain_state
                FOR EACH ROW EXECUTE FUNCTION audit_log_chain_state_guard()');

            return;
        }

        throw new RuntimeException("Append-only activity logs are not supported for the [{$driver}] database driver.");
    }

    private function dropTriggers(Connection $connection, string $tableName): void
    {
        $driver = $connection->getDriverName();
        $table = $this->quoteIdentifier($tableName, $driver);

        if ($driver === 'mysql') {
            foreach ([
                'audit_activity_log_insert_guard',
                'audit_activity_log_no_update',
                'audit_activity_log_no_delete',
                'audit_log_chain_state_update_guard',
                'audit_log_chain_state_no_delete',
            ] as $trigger) {
                $connection->unprepared("DROP TRIGGER IF EXISTS `{$trigger}`");
            }

            return;
        }

        if ($driver === 'sqlite') {
            foreach ([
                'audit_activity_log_insert_guard',
                'audit_activity_log_no_update',
                'audit_activity_log_no_delete',
                'audit_log_chain_state_update_guard',
                'audit_log_chain_state_no_delete',
            ] as $trigger) {
                $connection->unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }

            return;
        }

        if ($driver === 'pgsql') {
            $connection->unprepared("DROP TRIGGER IF EXISTS audit_activity_log_guard ON {$table}");
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_activity_log_guard()');
            $connection->unprepared('DROP TRIGGER IF EXISTS audit_log_chain_state_guard ON audit_log_chain_state');
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_log_chain_state_guard()');
        }
    }

    /** @return literal-string */
    private function quoteIdentifier(string $identifier, string $driver): string
    {
        $this->assertIdentifier($identifier);

        $quotedIdentifier = match ($driver) {
            'mysql' => '`'.$identifier.'`',
            'pgsql' => '"'.$identifier.'"',
            default => '"'.$identifier.'"',
        };

        /** @var literal-string&non-falsy-string $quotedIdentifier */
        return $quotedIdentifier;
    }

    private function assertIdentifier(string $identifier): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new RuntimeException('The configured activity log table name is not a valid identifier.');
        }
    }
};
