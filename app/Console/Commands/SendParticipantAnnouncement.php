<?php

namespace App\Console\Commands;

use App\Services\ParticipantAnnouncementService;
use Illuminate\Console\Command;

/** Does nothing until someone presses Start on the "Email Imported Participants" page. */
class SendParticipantAnnouncement extends Command
{
    protected $signature = 'participants:send-announcement {--limit=10 : Most people to email in one run}';

    protected $description = 'Email the next few people imported from the old learning site';

    public function handle(ParticipantAnnouncementService $announcements): int
    {
        if (! $announcements::ready()) {
            $this->warn('The announcement tables are missing. Run the migrations first.');

            return self::SUCCESS;
        }

        $this->info('Sent '.$announcements->sendBatch(max(1, (int) $this->option('limit'))).' email(s).');

        return self::SUCCESS;
    }
}
