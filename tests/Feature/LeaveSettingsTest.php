<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\LeaveService;
use App\Services\LeaveSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveSettingsTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $annual;
    private User $hr;
    private User $me;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 09:00:00');
        LeaveType::query()->delete();
        $this->annual = LeaveType::create(['name' => 'Annual Leave', 'code' => 'ANNUAL', 'default_days' => 21, 'is_active' => true]);
        $this->hr = $this->staff('Harriet HR', ['hr']);
        $this->me = $this->staff('Erin Employee');
        $this->employee = Employee::create(['user_id' => $this->me->id, 'employee_number' => 'EMP-9', 'status' => 'active']);
    }

    private function staff(string $name, array $roles = []): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug)]));
        }

        return $user;
    }

    public function test_only_hr_and_administrators_can_open_leave_settings(): void
    {
        $this->actingAs($this->me)->get(route('admin.hr.leave-settings.index'))->assertForbidden();
        $this->actingAs($this->me)->post(route('admin.hr.leave-settings.types.store'), ['name' => 'Sneaky'])->assertForbidden();

        $this->actingAs($this->hr)->get(route('admin.hr.leave-settings.index'))->assertOk()
            ->assertSee('Leave Settings')->assertSee('Annual Leave')->assertSee('Add leave type');

        $admin = $this->staff('Ada Admin', ['administrator']);
        foreach (['types', 'rules', 'holidays', 'balances'] as $tab) {
            $this->actingAs($admin)->get(route('admin.hr.leave-settings.index', ['tab' => $tab]))->assertOk();
        }

        // HR see the link on the leave approvals page.
        $this->actingAs($this->hr)->get(route('admin.hr.leave.index'))->assertOk()
            ->assertSee(route('admin.hr.leave-settings.index'), false);
    }

    public function test_hr_adds_edits_and_removes_leave_types(): void
    {
        $this->actingAs($this->hr)->post(route('admin.hr.leave-settings.types.store'), [
            'name' => 'Study Leave', 'default_days' => '10', 'is_paid' => '1', 'requires_attachment' => '1', 'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.hr.leave-settings.index', ['tab' => 'types']));
        $study = LeaveType::where('name', 'Study Leave')->firstOrFail();
        $this->assertSame('STUDY_LEAVE', $study->code);
        $this->assertTrue($study->requires_attachment);

        $this->post(route('admin.hr.leave-settings.types.store'), ['name' => 'Annual Leave'])->assertSessionHasErrors('name');

        // Blank days = no limit; unticked boxes switch the flags off.
        $this->put(route('admin.hr.leave-settings.types.update', $study), ['name' => 'Study Leave', 'code' => 'STUDY', 'default_days' => ''])
            ->assertSessionHasNoErrors();
        $study->refresh();
        $this->assertNull($study->default_days);
        $this->assertFalse($study->is_active);
        $this->assertFalse($study->is_paid);
        $this->assertSame('STUDY', $study->code);

        // A type with requests is switched off, not deleted; an unused one is deleted.
        LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'days_requested' => 1, 'status' => 'submitted']);
        $this->delete(route('admin.hr.leave-settings.types.destroy', $this->annual))->assertSessionHas('success');
        $this->assertFalse($this->annual->fresh()->is_active);
        $this->delete(route('admin.hr.leave-settings.types.destroy', $study));
        $this->assertModelMissing($study);
    }

    public function test_working_week_and_public_holidays_change_how_days_are_counted(): void
    {
        $service = app(LeaveService::class);
        // Mon 14 – Sun 20 Dec 2026.
        $this->assertSame(5.0, $service->workingDays('2026-12-14', '2026-12-20'));

        $this->actingAs($this->hr)->put(route('admin.hr.leave-settings.rules.update'), [
            'working_weekdays' => [1, 2, 3, 4, 5, 6], 'min_notice_days' => 0, 'carry_over_max' => 5,
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.leave-settings.holidays.store'), ['date' => '2026-12-25', 'name' => 'Christmas Day'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.leave-settings.holidays.store'), ['date' => '2026-12-16', 'name' => 'Test Holiday'])->assertSessionHasNoErrors();

        $this->assertSame(5.0, $service->workingDays('2026-12-14', '2026-12-20')); // 6 working days minus the holiday
        $this->get(route('admin.hr.leave-settings.index', ['tab' => 'holidays', 'year' => 2026]))->assertOk()
            ->assertSee('Christmas Day')->assertSee('Test Holiday');

        $this->delete(route('admin.hr.leave-settings.holidays.destroy', '2026-12-16'))->assertSessionHas('success');
        $this->assertSame(6.0, $service->workingDays('2026-12-14', '2026-12-20'));

        // Copy to the next year.
        $this->post(route('admin.hr.leave-settings.holidays.copy'), ['from_year' => 2026, 'to_year' => 2027])->assertSessionHas('success');
        $this->assertArrayHasKey('2027-12-25', app(LeaveSettings::class)->holidayMap());

        $this->put(route('admin.hr.leave-settings.rules.update'), ['working_weekdays' => []])->assertSessionHasErrors('working_weekdays');
    }

    public function test_notice_period_and_balance_limit_apply_to_staff_requests(): void
    {
        $sick = LeaveType::create(['name' => 'Sick Leave', 'code' => 'SICK', 'default_days' => 30, 'is_active' => true]);
        $this->actingAs($this->hr)->put(route('admin.hr.leave-settings.rules.update'), [
            'working_weekdays' => [1, 2, 3, 4, 5], 'min_notice_days' => 7, 'notice_exempt_types' => [$sick->id], 'block_over_balance' => '1',
        ])->assertSessionHasNoErrors();

        // Annual leave next Monday is less than 7 days away; sick leave is exempt.
        $this->actingAs($this->me)->post(route('hr.leave.store'), [
            'leave_type_id' => $this->annual->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
        ])->assertSessionHasErrors(['start_date' => 'Annual Leave must be requested at least 7 days in advance.']);
        $this->post(route('hr.leave.store'), ['leave_type_id' => $sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10'])
            ->assertSessionHasNoErrors();

        // More days than the 21 allowed.
        $this->post(route('hr.leave.store'), ['leave_type_id' => $this->annual->id, 'start_date' => '2027-01-04', 'end_date' => '2027-02-12'])
            ->assertSessionHasErrors('end_date');
        $this->post(route('hr.leave.store'), ['leave_type_id' => $this->annual->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-23'])
            ->assertSessionHasNoErrors();

        // A weekend-only request takes no working days.
        $this->post(route('hr.leave.store'), ['leave_type_id' => $sick->id, 'start_date' => '2026-12-12', 'end_date' => '2026-12-13'])
            ->assertSessionHasErrors('end_date');
    }

    public function test_hr_sets_up_and_adjusts_yearly_balances(): void
    {
        LeaveType::create(['name' => 'Unpaid Leave', 'code' => 'UNPAID', 'default_days' => null, 'is_active' => true]);
        app(LeaveSettings::class)->saveRules(['working_weekdays' => [1, 2, 3, 4, 5], 'carry_over_max' => 5]);
        LeaveBalance::create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'year' => '2026', 'opening_balance' => 21, 'used' => 13, 'remaining' => 8]);
        LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'start_date' => '2027-01-05', 'end_date' => '2027-01-06', 'days_requested' => 2, 'status' => 'hr_approved']);
        $left = Employee::create(['user_id' => $this->staff('Lee Left')->id, 'employee_number' => 'EMP-10', 'status' => 'exited']);

        $this->actingAs($this->hr)->post(route('admin.hr.leave-settings.balances.set-up'), ['year' => 2027])
            ->assertSessionHas('success', 'Set up 1 balance for 2027.');

        $balance = LeaveBalance::where('employee_id', $this->employee->id)->where('year', '2027')->sole();
        $this->assertEquals(21, (float) $balance->opening_balance);
        $this->assertEquals(5, (float) $balance->adjustments); // 8 unused, capped at 5
        $this->assertEquals(2, (float) $balance->used);
        $this->assertEquals(24, (float) $balance->remaining);
        $this->assertFalse(LeaveBalance::where('employee_id', $left->id)->exists());

        // Running it again changes nothing.
        $this->post(route('admin.hr.leave-settings.balances.set-up'), ['year' => 2027])->assertSessionHas('success', 'Every current employee already has 2027 balances.');

        $this->get(route('admin.hr.leave-settings.index', ['tab' => 'balances', 'year' => 2027]))->assertOk()->assertSee('Erin Employee');

        $this->put(route('admin.hr.leave-settings.balances.update', $balance), ['opening_balance' => 25, 'accrued' => 0, 'adjustments' => -1, 'used' => 2])
            ->assertSessionHasNoErrors();
        $this->assertEquals(22, (float) $balance->fresh()->remaining);

        // Staff see the HR balance.
        $this->travelTo('2027-01-02 09:00:00');
        $this->actingAs($this->me)->get(route('hr.leave.index'))->assertOk()->assertSee('22 days left');

        $this->actingAs($this->hr)->delete(route('admin.hr.leave-settings.balances.destroy', $balance))->assertSessionHas('success');
        $this->assertModelMissing($balance);
    }
}
