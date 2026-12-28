<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskPeriodExportAndLeaveCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $report;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 09:00:00'); // a Wednesday
        [$this->me, $this->report, $this->stranger] = User::factory()->count(3)->create(['user_type' => 'staff', 'status' => 'active'])->all();
        Employee::create(['user_id' => $this->report->id, 'employee_number' => 'E-2', 'supervisor_user_id' => $this->me->id]);
    }

    private function task(string $title, string $due, ?User $who = null, array $extra = []): Task
    {
        $who ??= $this->me;

        return Task::create($extra + ['title' => $title, 'assigned_to' => $who->id, 'created_by' => $who->id, 'due_date' => $due, 'priority' => 'medium', 'status' => 'not_started', 'progress_percent' => 0]);
    }

    private function csv(array $query): string
    {
        return $this->actingAs($this->me)->get(route('staff.tasks.index', ['export' => 'csv'] + $query))->assertOk()->streamedContent();
    }

    public function test_weekly_and_monthly_exports_hold_only_that_period(): void
    {
        $this->task('Sunday task', '2026-12-13');
        $this->task('Next Monday task', '2026-12-14');
        $this->task('First of month', '2026-12-01');
        $this->task('Last of month', '2026-12-31');
        $this->task('January task', '2027-01-01');
        $this->task('Old but finished now', '2026-10-01', null, ['status' => 'completed', 'completed_at' => '2026-12-08 16:00:00']);

        $week = $this->csv(['period' => 'week', 'week' => '2026-12-09']);
        foreach (['Sunday task', 'Old but finished now'] as $in) $this->assertStringContainsString($in, $week);
        foreach (['Next Monday', 'First of month', 'January'] as $out) $this->assertStringNotContainsString($out, $week);

        $month = $this->csv(['period' => 'month', 'month' => '2026-12']);
        foreach (['Sunday task', 'Next Monday', 'First of month', 'Last of month', 'Old but finished now'] as $in) $this->assertStringContainsString($in, $month);
        $this->assertStringNotContainsString('January', $month);
        $this->assertStringContainsString('January', $this->csv(['period' => 'month', 'month' => '2027-01']));

        $key = \App\Support\Export\TableExport::columnKey('Task');
        $only = $this->csv(['period' => 'month', 'month' => '2026-12', 'export_columns' => [$key]]);
        $this->assertStringContainsString('First of month', $only);
        $this->assertStringNotContainsString('Priority', $only);

        foreach (['week', 'month'] as $period) {
            $pdf = $this->get(route('staff.tasks.index', ['export' => 'pdf', 'period' => $period]))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
        $this->csv(['period' => 'month', 'month' => 'nonsense']);
        $this->get(route('staff.tasks.index'))->assertOk()->assertSee('Weekly / monthly export')->assertSee('December 2026');
    }

    public function test_only_your_own_team_can_be_exported(): void
    {
        $this->task('My own work', '2026-12-10');
        $this->task('Team work', '2026-12-10', $this->report);
        $this->task('Secret work', '2026-12-10', $this->stranger);

        $this->assertStringContainsString('Team work', $this->csv(['period' => 'week', 'who' => 'team']));
        $this->assertStringContainsString('Team work', $this->csv(['period' => 'week', 'who' => $this->report->id]));
        $other = $this->csv(['period' => 'week', 'who' => $this->stranger->id]);
        $this->assertStringNotContainsString('Secret work', $other);
        $this->assertStringContainsString('My own work', $other);
    }

    public function test_my_leave_shows_statistics_cards(): void
    {
        $annual = LeaveType::firstOrCreate(['name' => 'Annual Leave'], ['code' => 'AL', 'default_days' => 21, 'is_active' => true]);
        $annual->update(['default_days' => 21, 'is_active' => true]);
        $employee = Employee::create(['user_id' => $this->me->id, 'employee_number' => 'E-1']);
        $this->actingAs($this->me)->get(route('hr.leave.index'))->assertOk()->assertSee('No approved leave ahead');

        foreach ([['hr_approved', '2026-03-02', '2026-03-06', 5], ['hr_approved', '2026-12-21', '2026-12-22', 2], ['submitted', '2026-12-28', '2026-12-28', 1], ['rejected', '2026-06-01', '2026-06-03', 3]] as [$status, $from, $to, $days]) {
            LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $annual->id, 'start_date' => $from, 'end_date' => $to, 'days_requested' => $days, 'status' => $status]);
        }

        $this->get(route('hr.leave.index'))->assertOk()
            ->assertSee('Annual Leave left')->assertSee('13 days')
            ->assertSee('1 day requested')->assertSee('7 days')
            ->assertSee('5 days used · 2 days still to come')
            ->assertSee('21 Dec 2026')->assertSee('Not approved this year');
    }
}
