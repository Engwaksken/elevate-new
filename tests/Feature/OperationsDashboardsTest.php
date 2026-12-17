<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\BudgetLine;
use App\Models\FundingSource;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffComplaint;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Dashboard\DonorReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsDashboardsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role, array $permissions = []): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $model = Role::firstOrCreate(['slug' => $role], ['name' => ucfirst($role)]);
        foreach ($permissions as $slug) {
            $model->permissions()->syncWithoutDetaching(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => explode('.', $slug)[0]]));
        }
        $user->roles()->attach($model);

        return $user;
    }

    private function seedWork(User $user): void
    {
        $plan = Workplan::forceCreate(['title' => 'Plan', 'created_by' => $user->id, 'status' => 'approved', 'start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear()]);
        FundingSource::query()->delete();
        FundingSource::create(['name' => 'Donor A', 'code' => 'DA']);
        $mixed = Activity::create(['workplan_id' => $plan->id, 'title' => 'Mixed', 'funding_source' => 'Donor A', 'status' => 'in_progress', 'end_date' => today()->subDay()]);
        $done = Activity::create(['workplan_id' => $plan->id, 'title' => 'Done', 'funding_source' => 'Donor A', 'status' => 'completed']);
        Activity::create(['workplan_id' => $plan->id, 'title' => 'Nobody', 'status' => 'planned']);
        $line = fn ($a, $amount, $currency, $source) => BudgetLine::create(['activity_id' => $a->id, 'description' => 'Line', 'quantity' => 1, 'unit_cost' => $amount, 'frequency' => 1, 'currency' => $currency, 'funding_source' => $source]);
        $own = $line($mixed, 1000, 'UGX', null);
        $line($mixed, 500, 'UGX', 'Donor B');
        $line($done, 200, 'USD', 'Donor A');
        $voucher = fn ($n, $amount, $status, $at) => PaymentVoucher::create(['voucher_number' => $n, 'payee_name' => 'X', 'payee_type' => 'staff', 'budget_line_id' => $own->id, 'description' => 'x', 'amount' => $amount, 'voucher_date' => today(), 'status' => $status, 'paid_at' => $at, 'prepared_by' => $user->id]);
        $voucher('V1', 300, 'paid', now());
        $voucher('V2', 100, 'paid', now()->subYear());
        $voucher('V3', 700, 'approved', null);
    }

    public function test_donor_rows_split_money_by_donor_and_currency(): void
    {
        $this->seedWork($this->staff('super-administrator'));
        Asset::create(['asset_code' => 'A1', 'description' => 'Laptop', 'funding_source' => 'Donor A', 'status' => 'available']);

        $rows = app(DonorReportService::class)->rows(now()->year)->keyBy('donor');

        $this->assertSame(['Donor A', 'Donor B', DonorReportService::NO_DONOR], $rows->keys()->all());
        $a = $rows['Donor A'];
        $this->assertSame([2, 1, 1, 1], [$a['activities'], $a['completed'], $a['late'], $a['assets']]);
        $this->assertEquals(['budget' => 1000, 'paid' => 400, 'year' => 300, 'committed' => 700, 'available' => -100, 'used' => 40], $a['money']['UGX']);
        $this->assertEquals(200, $a['money']['USD']['budget']);
        $this->assertFalse($a['report'], 'a line without its own donor is missing from the filtered finance report');
        $this->assertTrue($rows['Donor B']['report']);
        $this->assertSame(1, $rows[DonorReportService::NO_DONOR]['activities']);
    }

    public function test_executive_dashboard_shows_donors_and_money_only_to_finance_viewers(): void
    {
        $admin = $this->staff('super-administrator');
        $this->seedWork($admin);
        $url = route('admin.executive-dashboard');

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Donor reporting')->assertSee('Donor B')->assertSee('Paid to date');
        $csv = $this->get($url.'?export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Donor A', $csv);
        $this->assertStringContainsString('Budget', $csv);
        $this->get($url.'?export=pdf')->assertOk();

        $meal = $this->staff('meal-lead', ['reports.view']);
        $this->actingAs($meal)->get($url)->assertOk()->assertSee('Donor B')->assertDontSee('Paid to date');
        $this->assertStringNotContainsString('Budget', $this->get($url.'?export=csv')->streamedContent());
    }

    public function test_compliance_dashboard_lists_found_risks_and_keeps_complaints_to_their_handlers(): void
    {
        $admin = $this->staff('super-administrator');
        $this->seedWork($admin);
        $this->staff('hr');
        $director = $this->staff('executive-director', ['reports.view']);
        StaffComplaint::create(['reference' => 'C1', 'user_id' => $admin->id, 'recipient' => 'executive_director', 'category' => 'Other', 'subject' => 'S', 'details' => 'D', 'status' => 'submitted']);
        $url = route('admin.compliance.dashboard');

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Budget lines overspent or overcommitted')->assertSee('Activities past their end date')->assertDontSee('Staff complaints still open');
        $this->actingAs($director)->get($url)->assertOk()->assertSee('Staff complaints still open');
    }

    public function test_assets_and_administration_dashboards(): void
    {
        $admin = $this->staff('super-administrator');
        $asset = Asset::create(['asset_code' => 'A1', 'description' => 'Laptop', 'purchase_price' => 2000000, 'currency' => 'UGX', 'status' => 'assigned']);
        AssetAssignment::create(['asset_id' => $asset->id, 'assigned_to_user_id' => $admin->id, 'assigned_date' => today()->subMonth(), 'expected_return_date' => today()->subDay(), 'status' => 'active']);

        $this->actingAs($admin)->get(route('admin.assets.dashboard'))->assertOk()->assertSee('A1 Laptop')->assertSee('2M');
        $this->get(route('admin.administration.dashboard'))->assertOk()->assertSee('Purchase requests to approve');
        $this->get(route('admin.dashboard'))->assertOk()->assertSeeInOrder(['My dashboard', 'Administration', 'Procurement', 'Compliance &amp; Risks', 'Assets', 'Executive Dashboard'], false);
    }

    public function test_people_without_the_tab_cannot_open_the_pages(): void
    {
        $meal = $this->staff('meal-lead', ['reports.view']);
        foreach (['admin.administration.dashboard', 'admin.compliance.dashboard', 'admin.assets.dashboard'] as $route) {
            $this->actingAs($meal)->get(route($route))->assertForbidden();
        }
        $stores = $this->staff('asset-stores-officer', ['assets.view']);
        $this->actingAs($stores)->get(route('admin.assets.dashboard'))->assertOk();
        $lead = $this->staff('operations-lead', ['finance.view']);
        $this->actingAs($lead)->get(route('admin.administration.dashboard'))->assertOk()->assertSee('Requisitions to decide')->assertDontSee('Purchase requests to approve');
    }
}
