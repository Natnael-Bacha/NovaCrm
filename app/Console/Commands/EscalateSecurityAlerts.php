<?php

namespace App\Console\Commands;

use App\Services\SecurityAlertService;
use Illuminate\Console\Command;

final class EscalateSecurityAlerts extends Command
{
    protected $signature = 'security:escalate-alerts';

    protected $description = 'Remind administrators about unacknowledged security alerts.';

    public function handle(SecurityAlertService $alerts): int
    {
        $count = $alerts->escalateUnacknowledgedAlerts();

        $this->info(sprintf('Sent %d security alert escalation reminder(s).', $count));

        return self::SUCCESS;
    }
}
