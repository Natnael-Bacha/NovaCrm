<?php

namespace App\Console\Commands;

use App\Services\ActivityLogCryptography;
use App\Models\SecurityAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneActivityLogs extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Delete activity log entries older than twelve months.';

    public function handle(ActivityLogCryptography $cryptography): int
    {
        $verification = $cryptography->verify();

        if (! $verification['valid']) {
            $this->error(sprintf(
                'Refusing to prune activity logs because integrity verification failed at sequence %d (%s).',
                $verification['sequence'] ?? 0,
                $verification['reason'] ?? 'unknown',
            ));

            return self::FAILURE;
        }

        $connection = DB::connection(config('activitylog.database_connection'));
        $tableName = config('activitylog.table_name');
        $cutoff = now()->subMonths(12);
        $deleted = 0;

        while (true) {
            $oldestEntry = $connection->table($tableName)
                ->orderBy('sequence')
                ->first(['id', 'created_at']);

            if ($oldestEntry === null || $oldestEntry->created_at >= $cutoff->toDateTimeString()) {
                break;
            }

            $deleted += $connection->table($tableName)
                ->where('id', $oldestEntry->id)
                ->delete();
        }

        $deletedResolvedAlerts = SecurityAlert::query()
            ->where('status', 'resolved')
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '<', $cutoff)
            ->delete();

        $verification = $cryptography->verify();

        if (! $verification['valid']) {
            $this->error(sprintf(
                'Activity log integrity check failed after pruning at sequence %d (%s).',
                $verification['sequence'] ?? 0,
                $verification['reason'] ?? 'unknown',
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Pruned %d activity log entries and %d resolved alerts older than twelve months.',
            $deleted,
            $deletedResolvedAlerts,
        ));

        return self::SUCCESS;
    }
}
