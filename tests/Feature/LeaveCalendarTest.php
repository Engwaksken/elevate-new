<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\LeaveSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The leave calendar shows approved leave only, to staff only, and keeps the leave type private. */
class LeaveCalendarTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $sick;
    private User $supervisor;
    private Employee $amina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sick = LeaveType::create(['name' => 'Convalescence Leave', 'code' => 'CONV', 'is_active' => true]);
        $this->supervisor = $this->staff('Supervisor Person');
        $this->amina = $this->employee('Amina Away', ['supervisor_user_id' => $this->supervisor->id]);
    }

    private function staff(string $name, array $roles = []): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]));
        }

        return $user;
    }

    private function employee(string $name, array $extra = []): Employee
    {
        return Employee::create($extra + ['user_id' => $this->staff($name)->id, 'employee_number' => 'EMP-'.uniqid()]);
    }

    private function leave(Employee $employee, string $from, string $to, string $status = 'hr_approved'): LeaveRequest
    {
        return LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $this->sick->id, 'start_date' => $from, 'end_date' => $to,
            'days_requested' => 3, 'reason' => 'Private reason', 'status' => $status,
        ]);
    }

    public function test_only_finally_approved_leave_appears(): void
    {
        $this->leave($this->amina, '2026-11-02', '2026-11-04');
        foreach (['submitted', 'supervisor_approved', 'rejected', 'cancelled'] as $status) {
            $this->leave($this->employee("Person {$status}"), '2026-11-02', '2026-11-04', $status);
        }

        $this->actingAs($this->supervisor)->get(route('hr.leave-calendar', ['month' => '2026-11']))
            ->assertOk()->assertSee('Amina Away')->assertSee('data-calendar-tab', false)->assertSee('replaceState', false)
            ->assertDontSee('Person submitted')->assertDontSee('Person supervisor_approved')
            ->assertDontSee('Person rejected')->assertDontSee('Person cancelled');
        $this->get(route('hr.leave-calendar', ['month' => '2026-12']))->assertOk()->assertDontSee('Amina Away');
    }

    public function test_leave_across_months_skips_weekends_and_public_holidays(): void
    {
        app(LeaveSettings::class)->addHoliday('2026-12-01', 'Test Holiday');
        $this->leave($this->amina, '2026-11-27', '2026-12-02'); // Friday to Wednesday

        foreach (['2026-11', '2026-12'] as $month) {
            $response = $this->actingAs($this->supervisor)->get(route('hr.leave-calendar', ['month' => $month]))
                ->assertOk()->assertSee('Test Holiday')->assertViewHas('entries', fn ($e) => $e->count() === 1);
            $shown = array_keys($response->viewData('days'));
            $this->assertSame($month === '2026-11' ? ['2026-11-27', '2026-11-30', '2026-12-02'] : ['2026-11-30', '2026-12-02'], $shown);
        }
    }

    public function test_leave_type_is_shown_only_to_the_person_their_supervisor_and_hr(): void
    {
        $this->leave($this->amina, '2026-11-02', '2026-11-04');
        $url = route('hr.leave-calendar', ['month' => '2026-11']);

        foreach ([$this->amina->user, $this->supervisor, $this->staff('Hr Person', ['hr'])] as $viewer) {
            $this->actingAs($viewer)->get($url)->assertOk()->assertSee('Convalescence Leave')->assertDontSee('Private reason');
        }

        $this->actingAs($this->staff('Colleague'))->get($url)->assertOk()
            ->assertSee('Amina Away')->assertSee('On leave')->assertDontSee('Convalescence Leave')->assertDontSee('Private reason');
        $csv = $this->get($url.'&export=csv')->assertOk();
        $content = $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $csv->streamedContent() : $csv->getContent();
        $this->assertStringContainsString('Amina Away', $content);
        $this->assertStringNotContainsString('Convalescence Leave', $content);
    }

    public function test_it_filters_by_department(): void
    {
        $finance = Department::create(['name' => 'Test Finance', 'code' => 'TFIN']);
        $this->leave($this->amina, '2026-11-02', '2026-11-04');
        $this->leave($this->employee('Fatuma Finance', ['department_id' => $finance->id]), '2026-11-02', '2026-11-04');

        $this->actingAs($this->supervisor)->get(route('hr.leave-calendar', ['month' => '2026-11', 'department_id' => $finance->id]))
            ->assertOk()->assertSee('Fatuma Finance')->assertDontSee('Amina Away');
    }

    public function test_participants_and_board_members_cannot_open_it(): void
    {
        $this->get(route('hr.leave-calendar'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['user_type' => 'participant', 'status' => 'active']))
            ->get(route('hr.leave-calendar'))->assertForbidden();
        $this->actingAs($this->staff('Board Person', ['board-member']))->get(route('hr.leave-calendar'))->assertForbidden();
    }

    public function test_the_app_gets_the_same_calendar_with_the_same_privacy(): void
    {
        app(LeaveSettings::class)->addHoliday('2026-12-01', 'Test Holiday');
        $leave = $this->leave($this->amina, '2026-11-27', '2026-12-02');
        $this->leave($this->employee('Not Yet'), '2026-12-02', '2026-12-02', 'supervisor_approved');
        $url = '/api/v1/workspace/leave-calendar?month=2026-12';

        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs($this->supervisor);
        $data = $this->getJson($url)->assertOk()->assertJsonCount(1, 'entries')->assertJsonCount(31, 'days')
            ->assertJsonPath('title', 'December 2026')
            ->assertJsonPath('entries.0.type', 'Convalescence Leave')->assertJsonPath('entries.0.start_date', '2026-11-27')
            ->assertJsonPath('days.0', ['date' => '2026-12-01', 'holiday' => 'Test Holiday', 'away' => []])
            ->assertJsonPath('days.1.away', [$leave->id])->assertJsonPath('days.2.away', []);
        $this->assertStringNotContainsString('Private reason', $data->getContent());
        $this->getJson('/api/v1/workspace/leave')->assertOk()->assertJsonPath('can_see_calendar', true);
        $this->getJson('/api/v1/workspace/home')->assertOk()->assertJsonPath('access.leave_calendar', true);
        $this->getJson('/api/v1/workspace/leave-calendar?month=December')->assertUnprocessable();

        Sanctum::actingAs($this->staff('Colleague'));
        $this->getJson($url)->assertOk()->assertJsonPath('entries.0.type', 'On leave');

        $finance = Department::create(['name' => 'Test Finance', 'code' => 'TFIN']);
        $this->getJson($url.'&department_id='.$finance->id)->assertOk()->assertJsonCount(0, 'entries');

        Sanctum::actingAs($this->staff('Board Person', ['board-member']));
        $this->getJson($url)->assertForbidden();
    }
}
