<?php

namespace Tests\Feature;

use App\Models\AttendanceImport;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\RecordFile;
use App\Models\Role;
use App\Models\StaffComplaint;
use App\Models\StaffDocument;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Upload fields that take several files at once. */
class ManyFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);
        $this->me = $this->staff();
    }

    private function staff(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    public function test_leave_takes_several_documents_and_replaces_or_removes_them_together(): void
    {
        Employee::create(['user_id' => $this->me->id, 'employee_number' => 'E-1', 'status' => 'active', 'start_date' => '2025-01-01']);
        $type = LeaveType::create(['name' => 'Sick', 'code' => 'SK', 'days_allowed' => 20, 'is_active' => true, 'requires_attachment' => true]);
        $day = now()->addWeek()->startOfWeek()->toDateString();
        $form = ['leave_type_id' => $type->id, 'start_date' => $day, 'end_date' => $day];

        $this->actingAs($this->me)->post(route('hr.leave.store'), $form + ['attachment' => [$this->pdf('a.pdf'), UploadedFile::fake()->create('bad.exe', 5)]])->assertSessionHasErrors('attachment');
        $this->assertSame(0, LeaveRequest::count());

        $this->post(route('hr.leave.store'), $form + ['attachment' => [$this->pdf('a.pdf'), $this->pdf('letter.pdf'), $this->pdf('scan.pdf')]])->assertSessionHasNoErrors();
        $leave = LeaveRequest::sole();
        $this->assertSame(['letter.pdf', 'scan.pdf'], $leave->furtherFiles()->pluck('name')->all());
        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->get(route('hr.leave.index'))->assertOk()->assertSee('letter.pdf')->assertSee('name="attachment[]"', false);

        $url = route('hr.leave.attachment', [$leave, 'more' => $leave->furtherFiles()->first()->id]);
        $this->get($url)->assertOk();
        $this->actingAs($this->staff())->get($url)->assertForbidden();

        // New files take the place of all the old ones; an edit without files keeps them.
        $this->actingAs($this->me)->put(route('hr.leave.update', $leave), $form + ['reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame(2, RecordFile::count());
        $this->put(route('hr.leave.update', $leave), $form + ['attachment' => [$this->pdf('b.pdf'), $this->pdf('c.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['c.pdf'], $leave->furtherFiles()->pluck('name')->all());
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_complaints_take_one_file_or_several(): void
    {
        $form = ['recipient' => array_key_first(StaffComplaint::RECIPIENTS), 'category' => StaffComplaint::CATEGORIES[0], 'subject' => 'Noise', 'details' => 'Loud'];
        $this->actingAs($this->me)->post(route('staff.complaints.store'), $form + ['attachment' => $this->pdf('one.pdf')])->assertSessionHasNoErrors();
        $this->post(route('staff.complaints.store'), $form + ['attachment' => [$this->pdf('one.pdf'), $this->pdf('two.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], StaffComplaint::orderBy('id')->get()->map(fn ($c) => $c->furtherFiles()->count())->all());
        $this->post(route('staff.complaints.store'), $form + ['attachment' => array_map(fn ($i) => $this->pdf("$i.pdf"), range(1, 11))])->assertSessionHasErrors('attachment');

        // A file of one record cannot be reached through another.
        [$first, $second] = StaffComplaint::orderBy('id')->get()->all();
        $file = $second->furtherFiles()->first()->id;
        $this->get(route('staff.complaints.attachment', [$second, 'more' => $file]))->assertOk();
        $this->get(route('staff.complaints.attachment', [$first, 'more' => $file]))->assertNotFound();
        $this->actingAs($this->staff())->get(route('staff.complaints.attachment', [$second, 'more' => $file]))->assertForbidden();
    }

    public function test_staff_documents_keep_all_their_files_and_delete_them_together(): void
    {
        $this->actingAs($this->me)->post(route('staff.hr.documents.store'), ['title' => 'National ID', 'file' => [$this->pdf('front.pdf'), $this->pdf('back.pdf')]])->assertSessionHasNoErrors();
        $document = StaffDocument::sole();
        $this->get(route('staff.hr.index', ['tab' => 'documents']))->assertOk()->assertSee('front.pdf')->assertSee('back.pdf');
        $this->get(route('staff.hr.documents.download', [$document, 'more' => $document->furtherFiles()->first()->id]))->assertOk();
        $this->delete(route('staff.hr.documents.destroy', $document))->assertSessionHasNoErrors();
        $this->assertSame(0, RecordFile::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_several_clock_files_are_uploaded_and_a_bad_one_does_not_stop_the_rest(): void
    {
        $csv = fn ($day) => UploadedFile::fake()->createWithContent("day$day.csv", "Person ID,Name,Date Time,Event\n1,Ann,2026-06-0$day 08:00:00,In\n");
        $this->actingAs($this->staff('it-lead'))->post(route('admin.hr.attendance.imports.store'), ['file' => [$csv(1), UploadedFile::fake()->createWithContent('broken.csv', 'only one line'), $csv(2)]])
            ->assertRedirect(route('admin.hr.attendance.imports'))->assertSessionHas('success')->assertSessionHasErrors('file');
        $this->assertSame(['day1.csv', 'day2.csv'], AttendanceImport::orderBy('id')->pluck('file_name')->all());
        $this->get(route('admin.hr.attendance.imports'))->assertOk()->assertSee('broken.csv')->assertSee('name="file[]"', false);
    }
}
