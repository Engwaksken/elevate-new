<?php

namespace Tests\Feature;

use App\Models\ConceptNote;
use App\Models\Employee;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** The two migrations of this release go in and out without touching records that were there before. */
class FinanceAttendanceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $name): object
    {
        return require database_path('migrations/'.$name.'.php');
    }

    public function test_rolling_back_and_forward_keeps_existing_records(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $employee = Employee::create(['user_id' => $user->id, 'employee_number' => 'E1', 'status' => 'active']);
        $request = PurchaseRequest::create(['request_number' => 'PR-OLD', 'requester_user_id' => $user->id, 'justification' => 'Old request', 'currency' => 'UGX', 'estimated_total' => 500, 'status' => 'approved']);
        $note = ConceptNote::create(['reference_number' => 'CN-OLD', 'author_user_id' => $user->id, 'title' => 'Old note', 'status' => 'approved', 'total_amount' => 700]);
        $count = fn () => [DB::table('users')->count(), DB::table('employees')->count(), DB::table('purchase_requests')->count(), DB::table('concept_notes')->count(), DB::table('payment_vouchers')->count()];
        $before = $count();
        $grants = fn () => DB::table('permission_role')->where('role_id', '!=', Role::where('slug', 'super-administrator')->value('id'))->count();
        $given = $grants();

        $attendance = $this->migration('2026_12_31_000032_create_attendance_tables');
        $finance = $this->migration('2026_12_31_000031_create_staff_refunds_and_authorization');
        $attendance->down();
        $finance->down();
        $this->assertFalse(Schema::hasTable('staff_refunds'));
        $this->assertFalse(Schema::hasTable('attendance_punches'));
        $this->assertFalse(DB::table('permissions')->where('module', 'attendance')->exists());
        $this->assertSame($before, $count());
        $this->assertSame(['approved', 'Old request'], [$request->fresh()->status, $request->fresh()->justification]);

        $finance->up();
        $attendance->up();
        $this->assertSame($before, $count());
        $this->assertSame($given, $grants());
        // The viewer role gets every "*.view" permission: attendance must not be one of them.
        $this->assertFalse(Role::where('slug', 'viewer')->first()->permissions()->where('module', 'attendance')->exists());
        // What was approved before stays approved: it is never turned into an authorization.
        $this->assertSame(['approved', 'approved'], [$request->fresh()->status, $note->fresh()->status]);
        $this->assertSame(0, DB::table('finance_approval_actions')->count());
        $this->assertTrue(Role::where('slug', 'hr')->first()->permissions()->where('slug', 'attendance.manage')->exists());
        $this->assertSame($employee->id, Employee::sole()->id);
    }

    public function test_a_second_run_refuses_to_replace_records(): void
    {
        DB::table('attendance_schedules')->insert(['name' => 'Office', 'days' => '{}']);
        $this->expectException(RuntimeException::class);
        $this->migration('2026_12_31_000032_create_attendance_tables')->up();
    }
}
