<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Procurement Admin is for procurement officers, finance, management and
 * administrators; other staff raise requests from My Purchase Requests.
 */
class ProcurementAdminAccessTest extends TestCase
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

    public function test_plain_staff_cannot_open_procurement_admin_or_see_its_link(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('admin.procurement.requests.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('staff.purchase-requests.index'))
            ->assertOk()
            ->assertDontSee(route('admin.procurement.requests.index'), false)
            ->assertSee(route('staff.purchase-requests.index'), false);
    }

    public function test_procurement_officer_finance_and_administrators_have_access(): void
    {
        foreach (['procurement-officer', 'finance', 'administrator'] as $role) {
            $user = $this->staff($role);
            $this->actingAs($user)->get(route('admin.procurement.requests.index'))->assertOk();
            $this->actingAs($user)->get(route('staff.tasks.index'))->assertSee(route('admin.procurement.requests.index'), false);
        }
    }

    public function test_procurement_officers_see_approved_concept_notes_but_not_finance(): void
    {
        $officer = $this->staff('procurement-officer');
        foreach (['budget-lines.index', 'requisitions.index', 'vouchers.index', 'reports.budget-vs-actual', 'reconciliations.index', 'concept-notes.index'] as $page) {
            $this->actingAs($officer)->get(route('admin.finance.'.$page))->assertForbidden();
            $this->actingAs($this->staff('finance'))->get(route('admin.finance.'.$page))->assertOk();
        }

        $note = \App\Models\ConceptNote::create(['reference_number' => 'CN-1', 'title' => 'Field visit', 'author_user_id' => $officer->id, 'status' => 'approved', 'total_amount' => 5000, 'reviewed_at' => now(), 'sections' => []]);
        $this->actingAs($officer)->get(route('admin.procurement.dashboard'))->assertOk()
            ->assertSee(route('admin.finance.concept-notes.show', $note), false)
            ->assertDontSee(route('admin.finance.vouchers.index'), false)->assertDontSee(route('admin.finance.budget-lines.index'), false);
        $this->actingAs($officer)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertSee('Field visit')->assertDontSee(route('admin.finance.concept-notes.index').'"', false);
        $this->actingAs($officer)->get(route('admin.finance.concept-notes.pdf', $note))->assertOk();
        $note->update(['status' => 'submitted']);
        $this->actingAs($officer)->get(route('admin.finance.concept-notes.show', $note))->assertForbidden();
        $this->actingAs($this->staff('finance'))->get(route('admin.finance.concept-notes.show', $note))->assertOk();
        $this->actingAs($this->staff('hr'))->get(route('admin.finance.concept-notes.show', $note))->assertForbidden();
    }

    public function test_the_migration_only_removes_finance_access_from_procurement_officers(): void
    {
        $permission = \App\Models\Permission::where('slug', 'finance.view')->firstOrFail();
        $officers = Role::where('slug', 'procurement-officer')->firstOrFail();
        $officers->permissions()->attach($permission);
        $others = \Illuminate\Support\Facades\DB::table('permission_role')->count() - 1;

        $migration = require database_path('migrations/2026_12_31_000004_remove_finance_view_from_procurement_officers.php');
        $migration->up();
        $this->assertFalse($officers->permissions()->where('slug', 'finance.view')->exists());
        $this->assertSame($others, \Illuminate\Support\Facades\DB::table('permission_role')->count());
        $migration->down();
        $this->assertTrue($officers->permissions()->where('slug', 'finance.view')->exists());
    }

    public function test_role_grants_match_their_work(): void
    {
        $officer = $this->staff('procurement-officer');
        $finance = $this->staff('finance');

        foreach (['procurement.view', 'procurement.create', 'procurement.approve', 'procurement.receive'] as $permission) {
            $this->assertTrue($officer->hasPermission($permission), $permission);
        }
        $this->assertTrue($finance->hasPermission('procurement.approve'));
        $this->assertFalse($finance->hasPermission('procurement.create'));
        $this->assertFalse($finance->hasPermission('procurement.receive'));
    }
}
