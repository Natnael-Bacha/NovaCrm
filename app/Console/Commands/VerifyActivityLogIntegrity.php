<?php

namespace App\Console\Commands;

use App\Services\ActivityLogCryptography;
use Illuminate\Console\Command;

final class VerifyActivityLogIntegrity extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Verify encryption metadata and the activity log hash chain.';

    public function handle(ActivityLogCryptography $cryptography): int
    {
        $result = $cryptography->verify();

        if (! $result['valid']) {
            $this->error(sprintf(
                'Activity log integrity check failed at sequence %d (%s).',
                $result['sequence'] ?? 0,
                $result['reason'] ?? 'unknown',
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Activity log integrity verified: %d entries.',
            $result['entries_checked'],
        ));

        return self::SUCCESS;
    }
}
