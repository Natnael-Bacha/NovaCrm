<?php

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
        $driver = $connection->getDriverName();
        $table = $this->quoteIdentifier($tableName, $driver);

        Schema::connection($connectionName)->create('audit_log_retention_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('retained_through_sequence');
            $table->unsignedBigInteger('retained_through_id');
            $table->char('retained_through_hash', 64);
        });

        $connection->table('audit_log_retention_state')->insert([
            'id' => 1,
            'retained_through_sequence' => 0,
            'retained_through_id' => 0,
            'retained_through_hash' => self::ZERO_HASH,
        ]);

        $this->dropDeleteTrigger($connection, $table);

        if ($driver === 'mysql') {
            $connection->unprepared("CREATE TRIGGER `audit_activity_log_retention_delete` BEFORE DELETE ON {$table} FOR EACH ROW
                BEGIN
                    DECLARE retained_sequence BIGINT;
                    DECLARE retained_hash CHAR(64);
                    SELECT retained_through_sequence, retained_through_hash INTO retained_sequence, retained_hash
                    FROM audit_log_retention_state WHERE id = 1 FOR UPDATE;
                    IF OLD.created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 12 MONTH)
                        OR OLD.sequence <> retained_sequence + 1
                        OR BINARY OLD.previous_hash <> BINARY retained_hash THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only expired activity log entries can be pruned in sequence';
                    END IF;
                    UPDATE audit_log_retention_state
                    SET retained_through_sequence = OLD.sequence, retained_through_id = OLD.id,
                        retained_through_hash = OLD.entry_hash
                    WHERE id = 1;
                END");
            $connection->unprepared("CREATE TRIGGER `audit_log_retention_state_update_guard` BEFORE UPDATE ON `audit_log_retention_state` FOR EACH ROW
                BEGIN
                    IF NEW.id <> OLD.id OR NEW.retained_through_sequence <> OLD.retained_through_sequence + 1 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log retention checkpoint can only advance one entry';
                    END IF;
                END");
            $connection->unprepared("CREATE TRIGGER `audit_log_retention_state_no_insert` BEFORE INSERT ON `audit_log_retention_state` FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log retention state is immutable'");
            $connection->unprepared("CREATE TRIGGER `audit_log_retention_state_no_delete` BEFORE DELETE ON `audit_log_retention_state` FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log retention state is immutable'");

            return;
        }

        if ($driver === 'sqlite') {
            $connection->unprepared("CREATE TRIGGER audit_activity_log_retention_delete BEFORE DELETE ON {$table}
                BEGIN
                    SELECT CASE WHEN NOT (
                        julianday(OLD.created_at) < julianday('now', '-12 months')
                        AND OLD.sequence = (
                            SELECT retained_through_sequence + 1 FROM audit_log_retention_state WHERE id = 1
                        )
                        AND OLD.previous_hash = (
                            SELECT retained_through_hash FROM audit_log_retention_state WHERE id = 1
                        )
                    ) THEN RAISE(ABORT, 'Only expired activity log entries can be pruned in sequence') END;
                    UPDATE audit_log_retention_state
                    SET retained_through_sequence = OLD.sequence, retained_through_id = OLD.id,
                        retained_through_hash = OLD.entry_hash
                    WHERE id = 1;
                END");
            $connection->unprepared("CREATE TRIGGER audit_log_retention_state_update_guard BEFORE UPDATE ON audit_log_retention_state
                WHEN NEW.id <> OLD.id OR NEW.retained_through_sequence <> OLD.retained_through_sequence + 1
                BEGIN SELECT RAISE(ABORT, 'Activity log retention checkpoint can only advance one entry'); END");
            $connection->unprepared("CREATE TRIGGER audit_log_retention_state_no_insert BEFORE INSERT ON audit_log_retention_state
                BEGIN SELECT RAISE(ABORT, 'Activity log retention state is immutable'); END");
            $connection->unprepared("CREATE TRIGGER audit_log_retention_state_no_delete BEFORE DELETE ON audit_log_retention_state
                BEGIN SELECT RAISE(ABORT, 'Activity log retention state is immutable'); END");

            return;
        }

        if ($driver === 'pgsql') {
            $connection->unprepared("CREATE FUNCTION audit_activity_log_insert_update_guard() RETURNS trigger AS $$
                DECLARE current_sequence BIGINT;
                DECLARE current_hash CHAR(64);
                BEGIN
                    IF TG_OP = 'UPDATE' THEN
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
            $connection->unprepared("CREATE TRIGGER audit_activity_log_insert_update_guard BEFORE INSERT OR UPDATE ON {$table}
                FOR EACH ROW EXECUTE FUNCTION audit_activity_log_insert_update_guard()");
            $connection->unprepared("CREATE FUNCTION audit_activity_log_retention_delete_guard() RETURNS trigger AS $$
                DECLARE retained_sequence BIGINT;
                DECLARE retained_hash CHAR(64);
                BEGIN
                    SELECT retained_through_sequence, retained_through_hash INTO retained_sequence, retained_hash
                    FROM audit_log_retention_state WHERE id = 1 FOR UPDATE;
                    IF OLD.created_at >= CURRENT_TIMESTAMP - INTERVAL '12 months'
                        OR OLD.sequence <> retained_sequence + 1
                        OR OLD.previous_hash <> retained_hash THEN
                        RAISE EXCEPTION 'Only expired activity log entries can be pruned in sequence';
                    END IF;
                    UPDATE audit_log_retention_state
                    SET retained_through_sequence = OLD.sequence, retained_through_id = OLD.id,
                        retained_through_hash = OLD.entry_hash
                    WHERE id = 1;
                    RETURN OLD;
                END;
                $$ LANGUAGE plpgsql");
            $connection->unprepared("CREATE TRIGGER audit_activity_log_retention_delete BEFORE DELETE ON {$table}
                FOR EACH ROW EXECUTE FUNCTION audit_activity_log_retention_delete_guard()");
            $connection->unprepared("CREATE FUNCTION audit_log_retention_state_guard() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'INSERT' OR TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Activity log retention state is immutable';
                    END IF;
                    IF NEW.id <> OLD.id OR NEW.retained_through_sequence <> OLD.retained_through_sequence + 1 THEN
                        RAISE EXCEPTION 'Activity log retention checkpoint can only advance one entry';
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql");
            $connection->unprepared('CREATE TRIGGER audit_log_retention_state_guard BEFORE INSERT OR UPDATE OR DELETE ON audit_log_retention_state
                FOR EACH ROW EXECUTE FUNCTION audit_log_retention_state_guard()');

            return;
        }

        throw new RuntimeException("Activity log retention is not supported for the [{$driver}] database driver.");
    }

    public function down(): void
    {
        $connectionName = config('activitylog.database_connection');
        $tableName = (string) config('activitylog.table_name');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();
        $table = $this->quoteIdentifier($tableName, $driver);
        $state = $connection->table('audit_log_retention_state')->where('id', 1)->first();

        if ($state !== null && (int) $state->retained_through_sequence > 0) {
            throw new RuntimeException('Cannot roll back activity log retention after records have been pruned; restore from a backup.');
        }

        $this->dropRetentionTriggers($connection, $table);
        Schema::connection($connectionName)->dropIfExists('audit_log_retention_state');

        if ($driver === 'mysql') {
            $connection->unprepared("CREATE TRIGGER `audit_activity_log_no_delete` BEFORE DELETE ON {$table} FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity log entries are append-only'");

            return;
        }

        if ($driver === 'sqlite') {
            $connection->unprepared("CREATE TRIGGER audit_activity_log_no_delete BEFORE DELETE ON {$table}
                BEGIN SELECT RAISE(ABORT, 'Activity log entries are append-only'); END");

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
        }
    }

    /** @param literal-string $table */
    private function dropDeleteTrigger(Connection $connection, string $table): void
    {
        $driver = $connection->getDriverName();

        if ($driver === 'mysql') {
            $connection->unprepared('DROP TRIGGER IF EXISTS `audit_activity_log_no_delete`');

            return;
        }

        if ($driver === 'sqlite') {
            $connection->unprepared('DROP TRIGGER IF EXISTS audit_activity_log_no_delete');

            return;
        }

        if ($driver === 'pgsql') {
            $connection->unprepared("DROP TRIGGER IF EXISTS audit_activity_log_guard ON {$table}");
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_activity_log_guard()');
        }
    }

    /** @param literal-string $table */
    private function dropRetentionTriggers(Connection $connection, string $table): void
    {
        $driver = $connection->getDriverName();

        if ($driver === 'mysql') {
            foreach ([
                'audit_activity_log_retention_delete',
                'audit_log_retention_state_update_guard',
                'audit_log_retention_state_no_insert',
                'audit_log_retention_state_no_delete',
            ] as $trigger) {
                $connection->unprepared("DROP TRIGGER IF EXISTS `{$trigger}`");
            }

            return;
        }

        if ($driver === 'sqlite') {
            foreach ([
                'audit_activity_log_retention_delete',
                'audit_log_retention_state_update_guard',
                'audit_log_retention_state_no_insert',
                'audit_log_retention_state_no_delete',
            ] as $trigger) {
                $connection->unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }

            return;
        }

        if ($driver === 'pgsql') {
            $connection->unprepared("DROP TRIGGER IF EXISTS audit_activity_log_insert_update_guard ON {$table}");
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_activity_log_insert_update_guard()');
            $connection->unprepared("DROP TRIGGER IF EXISTS audit_activity_log_retention_delete ON {$table}");
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_activity_log_retention_delete_guard()');
            $connection->unprepared('DROP TRIGGER IF EXISTS audit_log_retention_state_guard ON audit_log_retention_state');
            $connection->unprepared('DROP FUNCTION IF EXISTS audit_log_retention_state_guard()');
        }
    }

    /** @return literal-string */
    private function quoteIdentifier(string $identifier, string $driver): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new RuntimeException('The configured activity log table name is not a valid identifier.');
        }

        $quotedIdentifier = $driver === 'mysql' ? '`'.$identifier.'`' : '"'.$identifier.'"';

        /** @var literal-string&non-falsy-string $quotedIdentifier */
        return $quotedIdentifier;
    }
};
