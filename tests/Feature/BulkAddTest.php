<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Workplan;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Adding many users, suppliers and budget lines at once; the Accountant role. */
class BulkAddTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function csv(array $rows, string $name = 'upload.csv'): UploadedFile
    {
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        rewind($out);

        return UploadedFile::fake()->createWithContent($name, stream_get_contents($out));
    }

    public function test_admin_uploads_many_users_with_roles_departments_and_branches(): void
    {
        Mail::fake();
        $admin = $this->staff('super-administrator');
        Department::create(['name' => 'Bulk Test Unit', 'code' => 'BTU', 'is_active' => true]);
        $branch = Branch::create(['name' => 'Kampala', 'code' => 'KLA', 'is_active' => true]);

        $this->assertStringContainsString('department', $this->actingAs($admin)->get(route('admin.users.import-template'))->assertOk()->streamedContent());
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('importUsersModal', false);

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $this->csv([
            ['Name', 'Email', 'Phone', 'User type', 'Roles', 'Department', 'Branches', 'Status'],
            ['Jane Staff', 'jane@example.org', '', 'staff', 'M&E Officer; Accountant', 'btu', '', ''],
            ['Paul Learner', 'Paul@Example.org', '', 'participant', 'student', '', 'Kampala', ''],
        ])])->assertRedirect(route('admin.users.index'))->assertSessionHas('success');

        $jane = User::where('email', 'jane@example.org')->firstOrFail();
        $this->assertTrue($jane->isStaff());
        $this->assertEqualsCanonicalizing(['me-officer', 'accountant'], $jane->roles->pluck('slug')->all());
        $this->assertSame(Department::where('code', 'BTU')->value('id'), (int) Employee::where('user_id', $jane->id)->firstOrFail()->department_id);
        $this->assertTrue((bool) $jane->must_change_password);

        $paul = User::where('email', 'paul@example.org')->firstOrFail();
        $this->assertSame('participant', $paul->user_type);
        $this->assertSame([$branch->id], $paul->branches->pluck('id')->all());
        $this->assertNull(Employee::where('user_id', $paul->id)->first());
    }

    public function test_a_bad_user_row_imports_nothing(): void
    {
        Mail::fake();
        $admin = $this->staff('super-administrator');
        $existing = User::factory()->create(['email' => 'taken@example.org']);

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $this->csv([
            ['name', 'email', 'user_type', 'roles'],
            ['Good Row', 'good@example.org', 'staff', ''],
            ['Taken', $existing->email, 'staff', ''],
            ['Wrong Role', 'wrong@example.org', 'participant', 'Finance'],
            ['No Email', '', 'staff', ''],
        ])])->assertSessionHas('import_errors', fn ($errors) => count($errors) === 3
            && str_contains($errors[0], 'Row 3') && str_contains($errors[0], 'already has an account')
            && str_contains($errors[1], 'staff role') && str_contains($errors[2], 'email is required'));

        $this->assertDatabaseMissing('users', ['email' => 'good@example.org']);
    }

    public function test_plain_staff_cannot_upload_users(): void
    {
        $this->actingAs($this->staff())->post(route('admin.users.import'), ['file' => $this->csv([['name', 'email'], ['A', 'a@example.org']])])->assertForbidden();
    }

    public function test_procurement_officer_uploads_suppliers_as_pending(): void
    {
        $officer = $this->staff('procurement-officer');
        Supplier::create(['name' => 'Existing Ltd', 'status' => 'approved']);

        $this->assertStringContainsString('bank_account_number', $this->actingAs($officer)->get(route('admin.procurement.suppliers.import-template'))->assertOk()->streamedContent());
        $this->actingAs($officer)->get(route('admin.procurement.suppliers.index'))->assertOk()->assertSee('importSuppliersModal', false);

        $this->actingAs($officer)->post(route('admin.procurement.suppliers.import'), ['file' => $this->csv([
            ['name', 'category', 'email', 'bank_account_number'],
            ['Existing Ltd', '', '', ''],
            ['Bad Mail Ltd', '', 'not-an-email', ''],
        ])])->assertSessionHas('import_errors', fn ($e) => count($e) === 2);
        $this->assertSame(1, Supplier::count());

        $this->actingAs($officer)->post(route('admin.procurement.suppliers.import'), ['file' => $this->csv([
            ['name', 'category', 'email', 'bank_account_number'],
            ['Kampala Stationers', 'Stationery', 'sales@example.com', '9030001'],
            ['Nile Caterers', 'Catering', '', ''],
        ])])->assertSessionHas('success');

        $supplier = Supplier::where('name', 'Kampala Stationers')->firstOrFail();
        $this->assertSame('pending', $supplier->status);
        $this->assertSame('9030001', $supplier->bank_account_number_encrypted);
        $this->assertSame(3, Supplier::count());
    }

    public function test_accountant_adds_several_budget_lines_and_uploads_more(): void
    {
        $accountant = $this->staff('accountant');
        $plan = Workplan::create(['title' => 'Plan 2027']);
        $visit = Activity::create(['workplan_id' => $plan->id, 'title' => 'Learning visit', 'activity_code' => 'A7', 'currency' => 'UGX']);
        $camp = Activity::create(['workplan_id' => $plan->id, 'title' => 'Bootcamp', 'activity_code' => 'A8']);

        $this->actingAs($accountant)->get(route('admin.finance.budget-lines.index'))->assertOk()
            ->assertSee('addLinesModal', false)->assertSee('importBudgetLinesModal', false);

        // Several rows in one form; empty rows are skipped.
        $this->actingAs($accountant)->post(route('admin.finance.budget-lines.store-many'), [
            'activity_id' => $visit->id, 'currency' => 'UGX',
            'lines' => [
                ['code' => '7.1', 'description' => 'Per diem', 'quantity' => 2, 'unit_cost' => 150000, 'frequency' => 3],
                ['code' => '7.2', 'description' => 'Vehicle hire', 'quantity' => 1, 'unit_cost' => 300000, 'frequency' => 4],
                ['code' => '', 'description' => '', 'quantity' => 1, 'unit_cost' => '', 'frequency' => 1],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, $visit->budgetLines()->count());
        $this->assertEquals(2100000, (float) $visit->fresh()->budget);

        $this->actingAs($accountant)->post(route('admin.finance.budget-lines.import'), ['file' => $this->csv([
            ['activity', 'code', 'description', 'category', 'quantity', 'unit_cost', 'frequency'],
            ['A8', '8.1', 'Venue', 'Meetings & workshops', '1', '1,000,000', '2'],
            ['Learning visit', '7.3', 'Fuel', 'travel & transport', '', '200000', ''],
        ])])->assertSessionHas('success');

        $this->assertEquals(2000000, (float) $camp->fresh()->budget);
        $this->assertEquals(2300000, (float) $visit->fresh()->budget);
        $this->assertSame('Travel & transport', BudgetLine::where('code', '7.3')->value('category'));
    }

    public function test_budget_line_upload_reports_problems_and_saves_nothing(): void
    {
        $finance = $this->staff('finance');
        $a = Workplan::create(['title' => 'Plan A']);
        $b = Workplan::create(['title' => 'Plan B']);
        Activity::create(['workplan_id' => $a->id, 'title' => 'One', 'activity_code' => 'A1']);
        Activity::create(['workplan_id' => $b->id, 'title' => 'Two', 'activity_code' => 'A1']);

        $file = [
            ['activity', 'description', 'unit_cost', 'category'],
            ['A1', 'Snacks', '5000', ''],
            ['Z9', 'Hall', 'abc', 'Food'],
        ];
        $this->actingAs($finance)->post(route('admin.finance.budget-lines.import'), ['file' => $this->csv($file)])
            ->assertSessionHas('import_errors', fn ($e) => count($e) === 2 && str_contains($e[0], 'matches 2 activities')
                && str_contains($e[1], 'no activity "Z9"') && str_contains($e[1], 'unknown category') && str_contains($e[1], 'not a number'));
        $this->assertSame(0, BudgetLine::count());

        // Choosing the workplan resolves the shared code.
        $this->actingAs($finance)->post(route('admin.finance.budget-lines.import'), ['workplan_id' => $b->id, 'file' => $this->csv(array_slice($file, 0, 2))])
            ->assertSessionHas('success');
        $this->assertSame('Two', BudgetLine::firstOrFail()->activity->title);
    }

    public function test_accountant_cannot_give_final_approval(): void
    {
        $accountant = $this->staff('accountant');
        $this->assertTrue($accountant->hasPermission('finance.manage'));
        $this->assertFalse($accountant->hasPermission('finance.approve'));
        $this->actingAs($this->staff())->post(route('admin.finance.budget-lines.import'), ['file' => $this->csv([['activity'], ['A1']])])->assertForbidden();
    }
}
