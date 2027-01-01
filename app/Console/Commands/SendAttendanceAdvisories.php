<?php

namespace App\Console\Commands;

use App\Services\Attendance\AdvisoryService;
use App\Services\Attendance\AttendanceImporter;
use Illuminate\Console\Command;

/** Sends released attendance messages still waiting, and drops uploads nobody finished within a week. */
class SendAttendanceAdvisories extends Command
{
    protected $signature = 'attendance:send-advisories {--limit=30}';

    protected $description = 'Send attendance messages HR released';

    public function handle(AdvisoryService $advisories, AttendanceImporter $importer): int
    {
        $this->info('Sent '.$advisories->sendWaiting((int) $this->option('limit')).' message(s).');
        $importer->prune();

        return self::SUCCESS;
    }
}
