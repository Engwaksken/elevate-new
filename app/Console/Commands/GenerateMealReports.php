<?php

namespace App\Console\Commands;

use App\Services\Meal\MealReportService;
use App\Services\NotificationDispatcher;
use App\Support\MealAccess;
use Illuminate\Console\Command;
use Throwable;

/**
 * Creates the monthly, quarterly and annual MEAL reports for the last
 * complete period when they don't exist yet, and tells MEAL staff.
 * Runs daily, so a missed day is caught up the next.
 */
class GenerateMealReports extends Command
{
    protected $signature = 'meal:generate-reports';

    protected $description = 'Generate due monthly, quarterly and annual MEAL reports';

    public function handle(MealReportService $reports, NotificationDispatcher $notify): int
    {
        $made = $reports->generateDue();

        if ($made === []) {
            $this->info('No reports due.');

            return self::SUCCESS;
        }

        $recipients = MealAccess::recipients();
        foreach ($made as $report) {
            $this->info('Generated: '.$report->title);
            if ($recipients->isNotEmpty()) {
                try {
                    $notify->notifyMany($recipients, 'meal_report', 'New report: '.$report->title,
                        'The figures are ready. Add the narrative and approve the report.', route('admin.meal.reports.show', $report), ['for_role' => 'MEAL']);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return self::SUCCESS;
    }
}
