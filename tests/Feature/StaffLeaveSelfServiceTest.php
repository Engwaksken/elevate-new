<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Staff edit or withdraw their own leave while nobody has approved it; once
 * approved they can only ask HR to cancel it, and HR accepts or declines.
 */
class StaffLeaveSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $type;
    private User $me;
    private User $supervisor;
    private User $hr;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 09:00:00');
        $this->type = LeaveType::firstOrCreate(['name' => 'Annual Leave'], ['code' => 'AL', 'default_days' => 21, 'is_active' => true]);
        $this->supervisor = $this->staff('Sam Supervisor');
        $this->hr = $this->staff('Harriet HR', ['hr']);
        $this->me = $this->staff('Erin Employee');
        $this->employee = Employee::create(['user_id' => $this->me->id, 'employee_number' => 'EMP-9', 'supervisor_user_id' => $this->supervisor->id]);
    }

    private function staff(string $name, array $roles = []): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug)]));
        }

        return $user;
    }

    private function leave(string $status, array $extra = []): LeaveRequest
    {
        return LeaveRequest::create($extra + [
            'employee_id' => $this->employee->id, 'leave_type_id' => $this->type->id,
            'start_date' => '2026-12-14', 'end_date' => '2026-12-16', 'days_requested' => 3,
            'reason' => 'Family visit', 'status' => $status,
        ]);
    }

    public function test_pending_leave_can_be_edited_and_withdrawn_by_its_owner(): void
    {
        $leave = $this->leave('submitted');

        $this->actingAs($this->me)->get(route('hr.leave.index'))->assertOk()
            ->assertSee('leave-edit-'.$leave->id, false)->assertSee('Cancel request');

        // Mon 14 – Mon 21 Dec = 6 working days.
        $this->actingAs($this->me)->put(route('hr.leave.update', $leave), [
            'leave_type_id' => $this->type->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-21', 'reason' => 'Longer trip',
        ])->assertSessionHasNoErrors()->assertRedirect(route('hr.leave.index'));
        $this->assertEquals(6, (float) $leave->fresh()->days_requested);
        $this->assertSame('Longer trip', $leave->fresh()->reason);
        $this->assertSame('submitted', $leave->fresh()->status);

        $this->actingAs($this->me)->post(route('hr.leave.cancel', $leave), ['cancellation_reason' => 'Plans changed'])->assertRedirect();
        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->supervisor->id)->where('type', 'leave_withdrawn')->exists());
    }

    public function test_reviewed_leave_cannot_be_edited_and_others_cannot_touch_it(): void
    {
        $reviewed = $this->leave('supervisor_approved');
        $this->actingAs($this->me)->put(route('hr.leave.update', $reviewed), [
            'leave_type_id' => $this->type->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-18',
        ])->assertSessionHas('error');
        $this->assertEquals(3, (float) $reviewed->fresh()->days_requested);

        $stranger = $this->staff('Someone Else');
        Employee::create(['user_id' => $stranger->id, 'employee_number' => 'EMP-10']);
        $this->actingAs($stranger)->post(route('hr.leave.cancel', $reviewed))->assertForbidden();
        $this->actingAs($stranger)->put(route('hr.leave.update', $this->leave('submitted')), [
            'leave_type_id' => $this->type->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
        ])->assertForbidden();

        // Supervisor-approved leave has taken no days yet, so the owner can still withdraw it.
        $this->actingAs($this->me)->post(route('hr.leave.cancel', $reviewed))->assertRedirect();
        $this->assertSame('cancelled', $reviewed->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->hr->id)->where('type', 'leave_withdrawn')->exists());
    }

    public function test_approved_leave_needs_hr_to_accept_the_cancellation_request(): void
    {
        LeaveBalance::create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->type->id, 'year' => 2026, 'opening_balance' => 21, 'accrued' => 0, 'used' => 3, 'adjustments' => 0, 'remaining' => 18]);
        $leave = $this->leave('hr_approved');

        $this->actingAs($this->me)->get(route('hr.leave.index'))->assertSee('Request cancellation');
        $this->actingAs($this->me)->post(route('hr.leave.cancel', $leave), ['cancellation_reason' => 'Project deadline moved'])->assertRedirect();

        $leave->refresh();
        $this->assertSame('hr_approved', $leave->status, 'Stays approved until HR decides.');
        $this->assertNotNull($leave->cancellation_requested_at);
        $this->assertSame('Project deadline moved', $leave->cancellation_reason);
        $this->assertTrue(UserNotification::where('user_id', $this->hr->id)->where('type', 'leave_cancellation_requested')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->supervisor->id)->where('type', 'leave_cancellation_requested')->exists());

        // Asking twice is refused.
        $this->actingAs($this->me)->post(route('hr.leave.cancel', $leave))->assertSessionHas('error');

        $this->actingAs($this->hr)->get(route('admin.hr.leave.index', ['status' => 'cancellation_requested']))
            ->assertOk()->assertSee('Cancellation requested')->assertSee('Project deadline moved');

        $this->actingAs($this->hr)->post(route('admin.hr.leave.cancel', $leave))->assertRedirect();
        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertEquals(21, (float) LeaveBalance::first()->remaining);
        $this->assertTrue(UserNotification::where('user_id', $this->me->id)->where('type', 'leave_cancelled')->exists());
    }

    public function test_hr_can_decline_a_cancellation_request(): void
    {
        $leave = $this->leave('hr_approved', ['cancellation_requested_at' => now(), 'cancellation_reason' => 'Changed my mind']);

        // Supervisors cannot decide; only HR.
        $this->actingAs($this->supervisor)->post(route('admin.hr.leave.decline-cancellation', $leave))->assertForbidden();

        $this->actingAs($this->hr)->post(route('admin.hr.leave.decline-cancellation', $leave), ['decision_notes' => 'Cover already arranged'])->assertRedirect();
        $leave->refresh();
        $this->assertSame('hr_approved', $leave->status);
        $this->assertNull($leave->cancellation_requested_at);
        $this->assertStringContainsString('Cover already arranged', $leave->decision_notes);
        $this->assertTrue(UserNotification::where('user_id', $this->me->id)->where('type', 'leave_cancellation_declined')->exists());
    }

    public function test_leave_that_has_already_ended_cannot_be_cancelled(): void
    {
        $past = $this->leave('hr_approved', ['start_date' => '2026-11-02', 'end_date' => '2026-11-04']);

        $this->actingAs($this->me)->post(route('hr.leave.cancel', $past))->assertSessionHas('error');
        $this->assertNull($past->fresh()->cancellation_requested_at);
    }
}
