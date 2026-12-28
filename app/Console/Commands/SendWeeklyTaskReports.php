<?php

namespace App\Console\Commands;

use App\Mail\SystemMail;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationDispatcher;
use App\Services\WeeklyTaskReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Every Friday: email each staff member's weekly task report (PDF) to their supervisor,
 * with a copy to the staff member.
 * Each report is sent once per person per week, so a rerun only fills in failures.
 */
class SendWeeklyTaskReports extends Command
{
    protected $signature = 'tasks:send-weekly-reports
        {--week= : Any date in the week to report on (default: this week)}
        {--user= : Only this staff member (user id)}
        {--force : Send again even if this week\'s report was already sent}';

    protected $description = 'Email each staff member\'s weekly task report PDF to their supervisor';

    public function handle(WeeklyTaskReportService $reports, NotificationDispatcher $notifications): int
    {
        $weekStart = Carbon::parse($this->option('week') ?: today())->startOfWeek(Carbon::MONDAY);
        $weekKey = $weekStart->toDateString();
        $sent = $skipped = $failed = $copies = 0;

        $staff = User::query()
            ->where('user_type', 'staff')->where('status', 'active')
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('employees')->where('status', '!=', 'exited'))
            ->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('name')->get();

        foreach ($staff as $person) {
            $supervisor = $reports->supervisorFor($person);
            if (! $supervisor) {
                $skipped++;
                continue;
            }

            $alreadySent = UserNotification::where('user_id', $supervisor->id)
                ->where('type', 'weekly_task_report')
                ->where('data->staff_user_id', $person->id)
                ->where('data->week', $weekKey)
                ->exists();
            if ($alreadySent && ! $this->option('force')) {
                $skipped++;
                continue;
            }

            $data = $reports->data($person, $weekStart);
            $summary = $data['summary'];

            // Nothing planned, done or outstanding: no report to send.
            if ($summary['planned'] === 0 && $data['carriedOver']->isEmpty() && ! $data['report']) {
                $skipped++;
                continue;
            }

            $range = $weekStart->format('d M').' – '.$weekStart->copy()->endOfWeek()->format('d M Y');
            $teamUrl = route('staff.tasks.index', ['view' => 'team', 'member' => $person->id, 'week' => $weekKey]);

            $attachment = [
                'data' => $reports->pdf($person, $weekStart, $data),
                'name' => $reports->filename($person, $weekStart),
                'mime' => 'application/pdf',
            ];
            $report = $data['report'];
            $private = \App\Support\ExecutiveKpis::isPrivateUser($person->id);
            $ready = \App\Services\WeeklyReportService::ready() && ! $private;
            $figures = [
                "Tasks this week: {$summary['planned']} · Completed: {$summary['completed']} ({$summary['completion_rate']}%) · Done on time: {$summary['on_time']}",
                "Still open: {$summary['open']} · Overdue: {$summary['overdue']}",
            ];

            try {
                Mail::to($supervisor->email)->send(new SystemMail(
                    subjectLine: "Weekly task report: {$person->name} ({$range})",
                    heading: "{$person->name}'s week",
                    lines: array_merge(
                        ["Here is {$person->name}'s task report for the week of {$range}. The full report is attached as a PDF."],
                        $figures,
                        $ready ? [$report ? 'The weekly report has been submitted'.($report->status === 'accepted' ? ' and accepted.' : ' and waits for your review.') : 'The weekly report has not been submitted yet.'] : [],
                        ["{$person->name} has been sent a copy."],
                    ),
                    actionUrl: $report ? route('staff.weekly.show', $report) : $teamUrl,
                    actionLabel: $report ? 'Open the report' : 'Open team tasks',
                    greeting: 'Hello '.strtok((string) $supervisor->name, ' '),
                    files: [$attachment],
                ));
            } catch (\Throwable $e) {
                report($e);
                $failed++;
                $this->warn("Could not email {$person->name}'s report to {$supervisor->email}: ".$e->getMessage());
                continue;
            }

            // The staff member gets their own copy, addressed to them.
            if (filled($person->email)) {
                try {
                    Mail::to($person->email)->send(new SystemMail(
                        subjectLine: "Your weekly task report ({$range})",
                        heading: 'Your week',
                        lines: array_merge(
                            ["Here is your task report for the week of {$range}. A copy has been sent to your supervisor, {$supervisor->name}."],
                            $figures,
                            $ready && ! $report ? ['You have not submitted your weekly report yet. Open Weekly Report to send it today.'] : [],
                            ['The full report is attached as a PDF.'],
                        ),
                        actionUrl: route('staff.tasks.index', ['view' => 'week', 'week' => $weekKey]),
                        actionLabel: 'Open My Tasks',
                        greeting: 'Hello '.strtok((string) $person->name, ' '),
                        files: [$attachment],
                    ));
                    $copies++;
                } catch (\Throwable $e) {
                    // The supervisor already has the report; a failed copy is logged, not retried.
                    report($e);
                    $this->warn("Could not email {$person->name} their copy: ".$e->getMessage());
                }
            }

            // In-app record (also stops a second email for the same week).
            $notifications->notify(
                $supervisor,
                'weekly_task_report',
                "Weekly task report: {$person->name}",
                "{$summary['completed']} of {$summary['planned']} tasks completed ({$summary['completion_rate']}%), {$summary['overdue']} overdue. The PDF was emailed to you.",
                $teamUrl,
                ['staff_user_id' => $person->id, 'week' => $weekKey],
                false
            );
            $sent++;
        }

        $this->info("Weekly task reports for {$weekKey}: {$sent} sent to supervisors ({$copies} copies to staff), {$skipped} skipped, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
