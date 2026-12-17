<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\LeaveService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Gender, PWD status and impairments on users and employees; leave types that depend on gender. */
class PersonalDetailsAndGenderLeaveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        $this->admin = $this->staff('Ada Admin', 'super-administrator');
    }

    private function staff(string $name, ?string $role = null, ?string $gender = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }
        if ($gender) {
            $user->profile()->create(['gender' => $gender]);
        }

        return $user;
    }

    private function employee(string $name, ?string $gender = null): Employee
    {
        $user = $this->staff($name, null, $gender);

        return Employee::create(['user_id' => $user->id, 'employee_number' => 'EMP-T'.$user->id, 'status' => 'active']);
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }

    private function userForm(array $extra = []): array
    {
        return $extra + ['name' => 'Nora New', 'email' => 'nora@example.org', 'user_type' => 'staff', 'status' => 'active'];
    }

    public function test_hr_dashboard_leave_balances_can_be_filtered_searched_and_paged(): void
    {
        $this->actingAs($this->admin);
        $types = LeaveType::whereNull('gender')->orderBy('id')->take(2)->get();
        $people = collect(range(1, 12))->map(fn ($n) => $this->employee(sprintf('Person %02d', $n), 'male'));
        foreach ($people as $person) {
            foreach ($types as $type) {
                LeaveBalance::create(['employee_id' => $person->id, 'leave_type_id' => $type->id, 'year' => '2026', 'opening_balance' => 10, 'remaining' => 10]);
            }
        }
        $hidden = LeaveBalance::create(['employee_id' => $people[0]->id, 'leave_type_id' => $this->type('MATERNITY')->id, 'year' => '2026', 'opening_balance' => 60, 'used' => 0, 'remaining' => 60]);
        $get = fn (array $query = []) => $this->get(route('admin.hr.dashboard', $query))->assertOk()->viewData('leaveBalances');

        $this->assertSame([24, 10], [$get()->total(), $get()->count()]);
        $this->assertSame($people[0]->id, $get()->first()->employee_id);
        $this->assertSame(4, $get(['balances_page' => 3])->count());
        $this->assertSame(2, $get(['staff' => $people[3]->id])->total());
        $this->assertSame(12, $get(['leave_type' => $types[0]->id])->total());
        $this->assertSame(1, $get(['staff' => $people[3]->id, 'leave_type' => $types[0]->id])->total());
        $this->assertSame(2, $get(['search' => 'Person 07'])->total());
        $this->assertStringContainsString('leave_type='.$types[0]->id, $get(['leave_type' => $types[0]->id])->nextPageUrl());
        $this->get(route('admin.hr.dashboard', ['search' => 'nobody']))->assertSee('No leave balances match these filters.');

        $this->get(route('admin.hr.dashboard'))->assertSee('id="hr-leave-balances"', false)->assertSee('Upcoming interviews (0)')->assertSee('id="hr-vacancies"', false)->assertSee('id="hr-outstanding"', false);

        $hidden->update(['used' => 5]);
        $this->assertSame(25, $get()->total());
    }

    public function test_adding_a_user_records_gender_and_requires_the_impairment_for_a_pwd(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('admin.users.store'), $this->userForm(['gender' => 'female', 'is_pwd' => '1', 'disability_types' => ['']]))
            ->assertSessionHasErrors('disability_types');
        $this->post(route('admin.users.store'), $this->userForm(['gender' => 'female', 'is_pwd' => '1', 'disability_types' => ['', 'other']]))
            ->assertSessionHasErrors('disability_other');
        $this->assertDatabaseMissing('users', ['email' => 'nora@example.org']);

        $this->post(route('admin.users.store'), $this->userForm(['gender' => 'female', 'is_pwd' => '1', 'disability_types' => ['', 'visual', 'other'], 'disability_other' => 'Albinism']))
            ->assertSessionHasNoErrors();
        $nora = User::where('email', 'nora@example.org')->firstOrFail();
        $this->assertSame('female', $nora->profile->gender);
        $this->assertTrue($nora->profile->is_pwd);
        $this->assertSame(['visual', 'other'], $nora->profile->disability_types);
        $this->assertSame('Albinism', $nora->profile->disability_other);
        // The audit trail never holds the disability details.
        $this->assertStringNotContainsString('Albinism', DB::table('audit_logs')->get()->toJson());

        $this->get(route('admin.users.index', ['gender' => 'female', 'pwd' => 'yes']))->assertOk()->assertSee('nora@example.org')
            ->assertSee('Type of impairment')->assertSee('Visual impairment, Other (Albinism)');
        $this->get(route('admin.users.index', ['gender' => 'male', 'search' => 'nora']))->assertOk()->assertSee('No users found.');

        // Changing to "No" clears the impairments; a form without these fields leaves them alone.
        $this->put(route('admin.users.update', $nora), $this->userForm(['phone' => '0700']))->assertSessionHasNoErrors();
        $this->assertTrue($nora->fresh()->profile->is_pwd);
        $this->put(route('admin.users.update', $nora), $this->userForm(['gender' => 'female', 'is_pwd' => '0']))->assertSessionHasNoErrors();
        $this->assertFalse($nora->fresh()->profile->is_pwd);
        $this->assertNull($nora->fresh()->profile->disability_types);
    }

    public function test_employee_directory_shows_and_saves_the_same_details(): void
    {
        $employee = $this->employee('Peter Staff');
        $this->actingAs($this->admin)->put(route('admin.hr.employees.update', $employee), [
            'employee_number' => $employee->employee_number, 'status' => 'active',
            'gender' => 'male', 'is_pwd' => '1', 'disability_types' => ['', 'hearing'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('male', $employee->user->fresh()->profile->gender);

        $this->get(route('admin.hr.employees.show', $employee))->assertOk()->assertSee('Hearing impairment');
        $this->get(route('admin.hr.employees.index', ['gender' => 'male', 'pwd' => 'yes']))->assertOk()->assertSee('Peter Staff')->assertSee('Gender not recorded');
        $this->get(route('admin.hr.employees.index', ['gender' => 'female']))->assertOk()->assertDontSee('EMP-T'.$employee->user_id);

        // Someone who can only view the directory does not see disability details.
        $role = Role::create(['name' => 'Directory Viewer', 'slug' => 'directory-viewer']);
        $role->permissions()->attach(\App\Models\Permission::firstOrCreate(['slug' => 'employees.view'], ['name' => 'View employees', 'module' => 'hr']));
        $viewer = $this->staff('Vera Viewer', 'directory-viewer');
        $this->actingAs($viewer)->get(route('admin.hr.employees.show', $employee))->assertOk()->assertSee('Gender')->assertDontSee('Hearing impairment');
        $this->actingAs($viewer)->get(route('admin.hr.employees.index'))->assertOk()->assertDontSee('>PWD<', false);
    }

    public function test_bulk_upload_takes_gender_and_impairment(): void
    {
        $upload = function (array $row) {
            $csv = "name,email,gender,pwd,impairment\n".implode(',', $row)."\n";

            return $this->actingAs($this->admin)->post(route('admin.users.import'), ['file' => UploadedFile::fake()->createWithContent('u.csv', $csv)]);
        };
        $upload(['Ivy', 'ivy@example.org', 'Femal', 'Yes', ''])->assertSessionHas('import_errors');
        $this->assertDatabaseMissing('users', ['email' => 'ivy@example.org']);

        $upload(['Ivy', 'ivy@example.org', 'Female', 'Yes', 'visual; Hearing impairment'])->assertSessionMissing('import_errors');
        $profile = User::where('email', 'ivy@example.org')->firstOrFail()->profile;
        $this->assertSame(['female', true, ['visual', 'hearing']], [$profile->gender, $profile->is_pwd, $profile->disability_types]);
    }

    public function test_leave_types_follow_gender(): void
    {
        $this->assertSame('female', $this->type('MATERNITY')->gender);
        $this->assertSame('male', $this->type('PATERNITY')->gender);
        $this->assertNull($this->type('ANNUAL')->gender);

        $john = $this->employee('John Staff', 'male');
        $mary = $this->employee('Mary Staff', 'female');
        $blank = $this->employee('Sam Staff');

        $this->actingAs($john->user)->get(route('hr.leave.index'))->assertOk()->assertSee('Paternity Leave')->assertDontSee('Maternity Leave');
        $this->actingAs($mary->user)->get(route('hr.leave.index'))->assertOk()->assertSee('Maternity Leave')->assertDontSee('Paternity Leave');
        $this->actingAs($blank->user)->get(route('hr.leave.index'))->assertOk()->assertSee('Your gender is not recorded');

        $request = fn (string $code) => ['leave_type_id' => $this->type($code)->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-15'];
        $this->actingAs($mary->user)->post(route('hr.leave.store'), $request('PATERNITY'))->assertSessionHasErrors('leave_type_id');
        $this->actingAs($blank->user)->post(route('hr.leave.store'), $request('PATERNITY'))->assertSessionHasErrors('leave_type_id');
        $this->actingAs($john->user)->post(route('hr.leave.store'), $request('PATERNITY'))->assertSessionHasNoErrors();

        // The app follows the same rule.
        Sanctum::actingAs($john->user, ['*']);
        $names = collect($this->getJson('/api/v1/workspace/leave')->assertOk()->json('types'))->pluck('name');
        $this->assertContains('Paternity Leave', $names);
        $this->assertNotContains('Maternity Leave', $names);

        // HR cannot change a man's request to maternity leave either.
        $leave = LeaveRequest::where('employee_id', $john->id)->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.hr.leave.update', $leave), $request('MATERNITY'))->assertSessionHasErrors('leave_type_id');

        app(LeaveService::class)->setUpBalances(2026);
        $has = fn (Employee $e, string $code) => LeaveBalance::where('employee_id', $e->id)->where('leave_type_id', $this->type($code)->id)->exists();
        $this->assertSame([true, false, true], [$has($mary, 'MATERNITY'), $has($john, 'MATERNITY'), $has($john, 'ANNUAL')]);
    }

    public function test_hr_chooses_who_can_take_a_leave_type(): void
    {
        $study = $this->type('STUDY');
        $this->actingAs($this->admin)->put(route('admin.hr.leave-settings.types.update', $study), [
            'name' => 'Study Leave', 'code' => 'STUDY', 'gender' => 'female', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('female', $study->fresh()->gender);
        $this->get(route('admin.hr.leave-settings.index'))->assertOk()->assertSee('Who can take it')->assertSee('Female staff only');
    }
}
