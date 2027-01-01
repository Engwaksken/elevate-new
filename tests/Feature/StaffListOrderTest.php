<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The employees, leave and users lists are by name and numbered from 1, also over several pages and in the exports. */
class StaffListOrderTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['Zoe Last', 'Ann First', 'Mia Middle'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $type = LeaveType::create(['name' => 'Annual', 'code' => 'AN', 'days_allowed' => 20, 'is_active' => true]);
        $admin = User::factory()->create(['name' => 'Aaa Admin', 'user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::where('slug', 'super-administrator')->firstOrFail());
        foreach (self::NAMES as $i => $name) {
            $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
            $employee = Employee::updateOrCreate(['user_id' => $user->id], ['employee_number' => 'T-'.$i, 'status' => 'active']);
            LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2027-02-01', 'end_date' => '2027-02-01', 'days_requested' => 1, 'status' => 'submitted']);
        }
        // Fills more than one page of ten.
        foreach (range(10, 19) as $n) {
            $user = User::factory()->create(['name' => "Bob $n", 'user_type' => 'staff', 'status' => 'active']);
            Employee::updateOrCreate(['user_id' => $user->id], ['employee_number' => 'B-'.$n, 'status' => 'active']);
        }
        $this->actingAs($admin);
    }

    /** @return array<int, string> number => name, from the first table of staff on the page */
    private function rows(string $route, array $query = []): array
    {
        $html = $this->get(route($route, $query))->assertOk()->getContent();
        preg_match_all('~<td>(\d+)</td>\s*<td>\s*(?:<a [^>]*>)?<strong>([^<]+)</strong>~', $html, $m);

        return array_combine(array_slice($m[1], 0, 13), array_slice($m[2], 0, 13));
    }

    public function test_leave_requests(): void
    {
        $this->assertSame([1 => 'Ann First', 2 => 'Mia Middle', 3 => 'Zoe Last'], $this->rows('admin.hr.leave.index'));
    }

    public function test_employees(): void
    {
        $rows = $this->rows('admin.hr.employees.index', ['per_page' => 10, 'search' => 'T-']);
        $this->assertSame([1 => 'Ann First', 2 => 'Mia Middle', 3 => 'Zoe Last'], array_slice($rows, 0, 3, true));
    }

    public function test_users_go_on_counting_on_the_next_page(): void
    {
        $this->assertSame([1 => 'Aaa Admin', 2 => 'Ann First', 3 => 'Bob 10'], array_slice($this->rows('admin.users.index', ['per_page' => 10]), 0, 3, true));
        $this->assertSame([11 => 'Bob 18', 12 => 'Bob 19', 13 => 'Mia Middle', 14 => 'Zoe Last'], $this->rows('admin.users.index', ['per_page' => 10, 'page' => 2]));
    }

    public function test_exports(): void
    {
        foreach (['admin.hr.leave.index', 'admin.hr.employees.index', 'admin.users.index'] as $route) {
            $response = $this->get(route($route, ['export' => 'csv']))->assertOk();
            $csv = $response->getContent() ?: $response->streamedContent();
            preg_match_all('/^"?(\d+)"?,"?([A-Z][a-z]+ [A-Z0-9][a-z0-9]+)/m', $csv, $m);
            $names = $m[2];
            sort($names);
            $this->assertSame($names, $m[2], $route);
            $this->assertGreaterThanOrEqual(3, count($m[1]), $route);
            $this->assertEquals(range(1, count($m[1])), array_map('intval', $m[1]), $route);
        }
    }
}
