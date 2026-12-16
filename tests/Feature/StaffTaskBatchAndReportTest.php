<?php

namespace Tests\Feature;

use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\AppraisalKpi;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StaffTaskBatchAndReportTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;
    private User $staff;
    private AppraisalKpi $kpi;
    private AppraisalKpi $otherKpi;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 10:00:00'); // Thursday; week starts Mon 28 Sep

        $this->supervisor = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => 'Sam Supervisor']);
        $this->staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => 'Olivia Officer']);
        $employee = Employee::create(['user_id' => $this->staff->id, 'employee_number' => 'EMP-001', 'supervisor_user_id' => $this->supervisor->id]);
        $cycle = AppraisalCycle::create(['name' => 'Annual 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $appraisal = Appraisal::create(['appraisal_cycle_id' => $cycle->id, 'employee_id' => $employee->id, 'manager_user_id' => $this->supervisor->id, 'status' => 'in_progress']);
        $kra = $appraisal->kras()->create(['title' => 'Graduate placement', 'weight' => 100]);
        $this->kpi = $kra->kpis()->create(['title' => 'Graduates placed in jobs', 'weight' => 60, 'position' => 1]);
        $this->otherKpi = $kra->kpis()->create(['title' => 'Employer partnerships', 'weight' => 40, 'position' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function task(array $attributes): Task
    {
        return Task::create($attributes + ['assigned_to' => $this->staff->id, 'created_by' => $this->staff->id, 'priority' => 'medium', 'status' => 'not_started', 'progress_percent' => 0]);
    }

    public function test_several_tasks_are_added_at_once_with_their_own_dates_and_kpis(): void
    {
        $this->actingAs($this->staff)->get(route('staff.tasks.index'))->assertOk()
            ->assertSee('New tasks')->assertSee('Add another task')->assertSee('Set date and time for all rows');

        $this->post(route('staff.tasks.store'), ['tasks' => [
            ['title' => 'Call 10 graduates', 'kpi' => 'a:'.$this->kpi->id, 'priority' => 'high', 'start_date' => '2026-10-01', 'due_date' => '2026-10-02'],
            ['title' => '', 'priority' => 'medium'], // blank row is ignored
            ['title' => 'Visit two employers', 'kpi' => 'a:'.$this->otherKpi->id, 'priority' => 'medium', 'start_date' => '2026-10-05', 'due_date' => '2026-10-09', 'description' => 'Nairobi CBD'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success', '2 tasks added.');

        $this->assertSame(2, Task::count());
        $first = Task::where('title', 'Call 10 graduates')->sole();
        $this->assertSame('2026-10-01', $first->start_date->toDateString());
        $this->assertSame('2026-10-02', $first->due_date->toDateString());
        $this->assertSame($this->kpi->id, $first->appraisal_kpi_id);
        $second = Task::where('title', 'Visit two employers')->sole();
        $this->assertSame('2026-10-09', $second->due_date->toDateString());
        $this->assertSame('Nairobi CBD', $second->description);
        $this->assertSame($this->staff->id, $second->assigned_to);
    }

    public function test_batch_rejects_bad_dates_and_foreign_kpis_without_saving_anything(): void
    {
        $this->actingAs($this->staff)->post(route('staff.tasks.store'), ['tasks' => [
            ['title' => 'Fine task', 'priority' => 'low', 'due_date' => '2026-10-02'],
            ['title' => 'Backwards', 'priority' => 'low', 'start_date' => '2026-10-05', 'due_date' => '2026-10-02'],
        ]])->assertSessionHasErrors('tasks');

        $this->post(route('staff.tasks.store'), ['tasks' => [['title' => 'x', 'priority' => 'low']], 'assigned_to' => $this->supervisor->id])
            ->assertSessionHasErrors('assigned_to');

        $this->post(route('staff.tasks.store'), ['tasks' => [['title' => '']]])->assertSessionHasErrors('tasks');
        $this->assertSame(0, Task::count());
    }

    public function test_supervisor_assigns_several_tasks_to_a_team_member(): void
    {
        $this->actingAs($this->supervisor)->post(route('staff.tasks.store'), ['assigned_to' => $this->staff->id, 'tasks' => [
            ['title' => 'Draft report', 'kpi' => 'a:'.$this->kpi->id, 'priority' => 'medium', 'due_date' => '2026-10-02'],
            ['title' => 'Book venue', 'priority' => 'low', 'due_date' => '2026-10-06'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success', '2 tasks assigned.');

        $this->assertSame(2, Task::where('assigned_to', $this->staff->id)->where('created_by', $this->supervisor->id)->count());
    }

    public function test_kpi_progress_uses_task_progress(): void
    {
        $this->task(['title' => 'Done one', 'appraisal_kpi_id' => $this->kpi->id, 'due_date' => '2026-09-29', 'status' => 'completed', 'progress_percent' => 100, 'completed_at' => '2026-09-29 12:00:00']);
        $this->task(['title' => 'Half way', 'appraisal_kpi_id' => $this->kpi->id, 'due_date' => '2026-10-02', 'status' => 'in_progress', 'progress_percent' => 50]);
        $this->task(['title' => 'Late one', 'appraisal_kpi_id' => $this->kpi->id, 'due_date' => '2026-09-20', 'status' => 'in_progress', 'progress_percent' => 0]);

        // (100 + 50 + 0) / 3 = 50%
        $this->actingAs($this->staff)->get(route('staff.tasks.index', ['view' => 'kpis']))->assertOk()
            ->assertSeeInOrder(['Graduates placed in jobs', '50%', '1/3 tasks done', 'week of 28 Sep: 1/2', '1 overdue']);
    }

    public function test_weekly_report_pdf_downloads_for_me_and_for_my_team_member(): void
    {
        $this->task(['title' => 'Place two graduates', 'appraisal_kpi_id' => $this->kpi->id, 'due_date' => '2026-09-30', 'status' => 'completed', 'progress_percent' => 100, 'completed_at' => '2026-09-30 15:00:00', 'outcome' => 'Both started']);
        $this->task(['title' => 'Old open thing', 'due_date' => '2026-09-15']);

        $response = $this->actingAs($this->staff)->get(route('staff.tasks.weekly-report', ['week' => '2026-10-01']));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('weekly-task-report-olivia-officer-2026-09-28.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->actingAs($this->supervisor)->get(route('staff.tasks.weekly-report', ['week' => '2026-10-01', 'member' => $this->staff->id]))
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=weekly-task-report-olivia-officer-2026-09-28.pdf');

        // Someone outside the team gets their own report, not the member's.
        $outsider = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => 'Owen Outsider']);
        $this->assertStringContainsString('owen-outsider', $this->actingAs($outsider)->get(route('staff.tasks.weekly-report', ['member' => $this->staff->id]))->headers->get('content-disposition'));
    }

    public function test_weekly_report_content(): void
    {
        $this->task(['title' => 'Place two graduates', 'appraisal_kpi_id' => $this->kpi->id, 'due_date' => '2026-09-30', 'status' => 'completed', 'progress_percent' => 100, 'completed_at' => '2026-09-30 15:00:00', 'outcome' => 'Both started at Andela']);
        $this->task(['title' => 'Follow up employers', 'appraisal_kpi_id' => $this->otherKpi->id, 'due_date' => '2026-10-02', 'progress_percent' => 40, 'status' => 'in_progress']);
        $this->task(['title' => 'Old open thing', 'due_date' => '2026-09-15']);

        $service = app(\App\Services\StaffTaskService::class);
        $weekStart = Carbon::parse('2026-09-28');
        $report = $service->weeklyReport(collect([$this->staff->id]), $weekStart);
        $html = view('staff.tasks.weekly-report', $report + [
            'person' => $this->staff, 'weekStart' => $weekStart, 'weekEnd' => $weekStart->copy()->endOfWeek(),
            'kpiSummary' => $service->kpiSummary($service->linkableKpis([$this->staff->id]), $weekStart),
        ])->render();

        $this->assertSame(['planned' => 2, 'completed' => 1, 'on_time' => 1, 'open' => 1, 'overdue' => 1, 'completion_rate' => 50, 'kpi_linked' => 2], $report['summary']);
        $this->assertStringContainsString('Olivia Officer', $html);
        $this->assertStringContainsString('Progress per KPI', $html);
        $this->assertStringContainsString('Employer partnerships', $html);
        $this->assertStringContainsString('Both started at Andela', $html);
        $this->assertStringContainsString('Carried over from earlier weeks', $html);
        $this->assertStringContainsString('Old open thing', $html);
    }
}
