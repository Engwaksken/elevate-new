<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\GenerateDailyItQueueReview;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('events:send-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('timetable:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('activities:send-reminders')->everyFiveMinutes()->withoutOverlapping();
// Delivers reminders queued through ReminderService (scheduled_reminders table).
Schedule::command('elevateher:send-reminders')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(function () {
    GenerateDailyItQueueReview::dispatch(now('Africa/Kampala')->toDateString());
})->dailyAt('00:00')->timezone('Africa/Kampala')->name('generate-daily-it-queue-review')->withoutOverlapping();

// Cached Word-to-PDF previews are rebuilt on demand, so old ones can go.
Schedule::call(function () {
    $directory = storage_path('app/previews');

    foreach (glob($directory.'/*.pdf') ?: [] as $file) {
        if (filemtime($file) < now()->subDays(7)->getTimestamp()) {
            @unlink($file);
        }
    }
})->daily()->name('prune-file-previews');

// Department document libraries: empty recycle-bin items older than 93 days.
Schedule::call(fn () => app(\App\Services\DocumentLibraryService::class)->purgeExpired())
    ->dailyAt('02:30')->name('purge-document-recycle-bin')->withoutOverlapping();

// HR compliance: chase staff with missing documents / unacknowledged policies (at most every 3 days each).
Schedule::command('hr:send-compliance-reminders')->weekdays()->at('08:00')->timezone('Africa/Kampala')->withoutOverlapping();
Schedule::command('hr:send-contract-expiry-reminders')->dailyAt('08:00')->timezone('Africa/Kampala')->withoutOverlapping();

// Operations records: remind owners before the due date, then escalate overdue ones.
Schedule::command('operations:send-reminders')->weekdays()->at('07:45')->timezone('Africa/Kampala')->withoutOverlapping();

// Staff task tracking: every Friday afternoon, email each staff member's weekly task report (PDF) to their supervisor.
Schedule::command('tasks:send-weekly-reports')->fridays()->at('16:00')->timezone('Africa/Kampala')->withoutOverlapping();
// Monthly, quarterly and annual MEAL reports for the period just ended (catches up if a day is missed).
Schedule::command('meal:generate-reports')->dailyAt('06:00')->timezone('Africa/Kampala')->withoutOverlapping();

// Working mornings: each staff member's top tasks, requests waiting on them and role priorities.
Schedule::command('staff:daily-reminders')->weekdays()->at('07:30')->timezone('Africa/Kampala')->withoutOverlapping();

// Refund receipts a queue worker has not read, then attendance advisories HR released.
Schedule::command('refunds:read-receipts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('attendance:send-advisories')->everyFiveMinutes()->withoutOverlapping();

// Birthday, public holiday and special-day messages: once per person, in batches through the day.
Schedule::command('greetings:send')->everyFiveMinutes()->timezone('Africa/Kampala')->between('08:00', '20:00')->withoutOverlapping();

// People imported from the old learning site: how to set a password. Sends only after Start is pressed on its page.
Schedule::command('participants:send-announcement')->everyFiveMinutes()->timezone('Africa/Kampala')->between('08:00', '18:00')->withoutOverlapping();
