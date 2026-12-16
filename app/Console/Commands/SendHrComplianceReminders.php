<?php

namespace App\Console\Commands;

use App\Models\HrPolicy;
use App\Services\HR\HrComplianceService;
use Illuminate\Console\Command;

/** Automatic reminders to staff with missing HR documents or unsigned policies. */
class SendHrComplianceReminders extends Command
{
    protected $signature = 'hr:send-compliance-reminders';
    protected $description = 'Remind staff about missing HR documents and policies they have not signed';

    public function handle(HrComplianceService $compliance): int
    {
        // Staff accounts created since a policy was published get it here; the reminder below tells them.
        HrPolicy::where('is_active', true)->get()->each(fn (HrPolicy $policy) => $compliance->sharePolicyWithEveryone($policy, notify: false));

        $sent = $compliance->sendReminders(null, 'all', true);
        $this->info("Reminded {$sent} staff member(s).");

        return self::SUCCESS;
    }
}
