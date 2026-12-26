<?php

namespace App\Console\Commands;

use App\Services\GreetingService;
use App\Support\GreetingAccess;
use Illuminate\Console\Command;

/** Runs through the day in small batches, so a holiday message to everyone does not flood the mail host. */
class SendGreetings extends Command
{
    protected $signature = 'greetings:send {--limit=200 : Most people to message in one run}';

    protected $description = 'Send today\'s birthday, public holiday and special-day messages';

    public function handle(GreetingService $greetings): int
    {
        if (! GreetingAccess::ready()) {
            $this->warn('The greeting tables are missing. Run the migrations first.');

            return self::SUCCESS;
        }

        $sent = $greetings->sendDue(today(), max(1, (int) $this->option('limit')));
        $this->info("Sent {$sent} message(s).");

        return self::SUCCESS;
    }
}
