<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $sick;
    private LeaveType $annual;
    private User $me;
    private User $supervisor;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-12-09 09:00:00');
        $this->sick = LeaveType::updateOrCreate(['code' => 'SICK'], ['name' => 'Sick Leave', 'default_days' => 30, 'requires_attachment' => true, 'is_active' => true]);
        $this->annual = LeaveType::updateOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual Leave', 'default_days' => 21, 'requires_attachment' => false, 'is_active' => true]);
        $this->supervisor = $this->staff('Sam Supervisor');
        $this->me = $this->staff('Erin Employee');
        $this->employee = Employee::create(['user_id' => $this->me->id, 'employee_number' => 'EMP-9', 'supervisor_user_id' => $this->supervisor->id]);
    }

    private function staff(string $name, array $roles = []): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug)]));
        }

        return $user;
    }

    private function pdf(string $name = 'medical-note.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'application/pdf');
    }

    public function test_form_offers_the_upload_for_types_that_need_it(): void
    {
        $this->actingAs($this->me)->get(route('hr.leave.index'))->assertOk()
            ->assertSee('enctype="multipart/form-data" data-leave-form', false)
            ->assertSee('name="attachment[]"', false)
            ->assertSee('value="'.$this->sick->id.'" data-needs-doc="1"', false)
            ->assertSee('value="'.$this->annual->id.'" data-needs-doc="0"', false);
    }

    public function test_types_needing_a_document_cannot_be_requested_without_one(): void
    {
        $this->actingAs($this->me)->post(route('hr.leave.store'), [
            'leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
        ])->assertSessionHasErrors('attachment');
        $this->assertSame(0, LeaveRequest::count());

        $this->post(route('hr.leave.store'), [
            'leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
            'attachment' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('attachment');

        $this->post(route('hr.leave.store'), [
            'leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'attachment' => $this->pdf(),
        ])->assertSessionHasNoErrors();
        $leave = LeaveRequest::sole();
        $this->assertNotNull($leave->attachment_path);
        Storage::disk('local')->assertExists($leave->attachment_path);

        // Types that don't need one still work without it.
        $this->post(route('hr.leave.store'), ['leave_type_id' => $this->annual->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-22'])
            ->assertSessionHasNoErrors();
    }

    public function test_only_the_employee_their_supervisor_and_hr_can_open_the_document(): void
    {
        $this->actingAs($this->me)->post(route('hr.leave.store'), [
            'leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'attachment' => $this->pdf(),
        ])->assertSessionHasNoErrors();
        $leave = LeaveRequest::sole();

        $this->get(route('hr.leave.index'))->assertSee(route('hr.leave.attachment', $leave), false);
        $this->get(route('hr.leave.attachment', $leave))->assertOk();
        $this->actingAs($this->supervisor)->get(route('hr.leave.attachment', $leave))->assertOk();
        $hr = $this->staff('Harriet HR', ['hr']);
        $this->actingAs($hr)->get(route('hr.leave.attachment', $leave))->assertOk();
        $this->actingAs($hr)->get(route('admin.hr.leave.index'))->assertSee(route('hr.leave.attachment', $leave), false);
        $this->actingAs($this->staff('Nosy Colleague'))->get(route('hr.leave.attachment', $leave))->assertForbidden();
    }

    public function test_editing_keeps_replaces_or_removes_the_document(): void
    {
        $this->actingAs($this->me)->post(route('hr.leave.store'), [
            'leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'attachment' => $this->pdf(),
        ]);
        $leave = LeaveRequest::sole();
        $first = $leave->attachment_path;

        // Keep: no new file needed when one is already attached.
        $this->put(route('hr.leave.update', $leave), ['leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11'])
            ->assertSessionHasNoErrors();
        $this->assertSame($first, $leave->fresh()->attachment_path);

        // Removing it from a type that needs one is refused.
        $this->put(route('hr.leave.update', $leave), ['leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'remove_attachment' => '1'])
            ->assertSessionHasErrors('attachment');

        // Replace: the old file is deleted.
        $this->put(route('hr.leave.update', $leave), ['leave_type_id' => $this->sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'attachment' => $this->pdf('new-note.pdf')])
            ->assertSessionHasNoErrors();
        $second = $leave->fresh()->attachment_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        // Switch to a type that doesn't need one and remove it.
        $this->put(route('hr.leave.update', $leave), ['leave_type_id' => $this->annual->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-21', 'remove_attachment' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertNull($leave->fresh()->attachment_path);
        Storage::disk('local')->assertMissing($second);
    }
}
