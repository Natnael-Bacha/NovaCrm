<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

final class RestoreDatabaseBackup extends Command
{
    protected $signature = 'backup:restore
        {--path= : Path to a .zip backup or a .sql dump file}
        {--latest : Use the latest local backup zip}
        {--database= : Target database connection name (must not be the default production connection unless --force)}
        {--force : Allow restoring into the configured default database connection}';

    protected $description = 'Restore a database backup into a target database (logs the operation).';

    public function handle(AuditLogger $auditLogger): int
    {
        $path = $this->resolvePath();
        if ($path === null) {
            return self::FAILURE;
        }

        $connection = (string) ($this->option('database') ?: config('database.default'));
        $default = (string) config('database.default');

        if ($connection === $default && ! $this->option('force')) {
            $this->error('Refusing to restore into the default database connection without --force. Use --database=<connection> for a safe restore test.');
            $this->log($auditLogger, 'backup.restore.failed', $path, $connection, ['reason' => 'default_connection_requires_force']);

            return self::FAILURE;
        }

        if (! is_array(config("database.connections.{$connection}"))) {
            $this->error("Database connection [{$connection}] is not configured.");
            $this->log($auditLogger, 'backup.restore.failed', $path, $connection, ['reason' => 'unknown_connection']);

            return self::FAILURE;
        }

        $dumpPath = $this->extractDumpPath($path);
        if ($dumpPath === null) {
            $this->log($auditLogger, 'backup.restore.failed', $path, $connection, ['reason' => 'dump_not_found']);

            return self::FAILURE;
        }

        $this->log($auditLogger, 'backup.restore.started', $path, $connection, ['dump' => $dumpPath]);

        try {
            $sql = File::get($dumpPath);
            if (trim($sql) === '') {
                throw new \RuntimeException('Dump file is empty.');
            }

            DB::connection($connection)->getPdo()->exec($sql);

            $this->info("Database restore completed into connection [{$connection}].");
            $this->log($auditLogger, 'backup.restore.completed', $path, $connection, ['dump' => $dumpPath]);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Restore failed: '.$e->getMessage());
            $this->log($auditLogger, 'backup.restore.failed', $path, $connection, [
                'dump' => $dumpPath,
                'exception_type' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return self::FAILURE;
        } finally {
            if (str_contains($dumpPath, DIRECTORY_SEPARATOR.'backup-restore-tmp'.DIRECTORY_SEPARATOR)) {
                @File::deleteDirectory(dirname($dumpPath, 2));
            }
        }
    }

    private function resolvePath(): ?string
    {
        $path = $this->option('path');

        if ($this->option('latest')) {
            $zip = collect(File::allFiles(storage_path('app/private')))
                ->filter(fn ($file) => str_ends_with(strtolower($file->getFilename()), '.zip'))
                ->sortByDesc(fn ($file) => $file->getMTime())
                ->first();

            if ($zip === null) {
                $this->error('No local backup zip found under storage/app/private.');

                return null;
            }

            $path = $zip->getPathname();
        }

        if (! is_string($path) || $path === '') {
            $this->error('Provide --path=<backup.zip|dump.sql> or --latest.');

            return null;
        }

        if (! File::exists($path)) {
            $this->error("Backup path not found: {$path}");

            return null;
        }

        return $path;
    }

    private function extractDumpPath(string $path): ?string
    {
        if (str_ends_with(strtolower($path), '.sql')) {
            return $path;
        }

        if (! str_ends_with(strtolower($path), '.zip')) {
            $this->error('Unsupported backup file. Provide a .zip or .sql file.');

            return null;
        }

        $extractTo = storage_path('app/backup-restore-tmp/'.now()->format('YmdHis'));
        File::ensureDirectoryExists($extractTo);

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->error('Could not open backup zip.');

            return null;
        }
        $zip->extractTo($extractTo);
        $zip->close();

        $dump = collect(File::allFiles($extractTo))
            ->first(fn ($file) => str_ends_with(strtolower($file->getFilename()), '.sql'));

        if ($dump === null) {
            $this->error('No .sql dump found inside the backup archive.');
            File::deleteDirectory($extractTo);

            return null;
        }

        return $dump->getPathname();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(AuditLogger $auditLogger, string $action, string $path, string $connection, array $properties = []): void
    {
        $auditLogger->record($action, array_merge([
            'component' => 'backup',
            'backup_path' => basename($path),
            'target_connection' => $connection,
        ], $properties));
    }
}
