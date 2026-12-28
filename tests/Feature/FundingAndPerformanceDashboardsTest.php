<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FundingOpportunity;
use App\Models\FundingSource;
use App\Models\IncomeRecord;
use App\Models\Indicator;
use App\Models\OperationsRecord;
use App\Models\OperationsSnapshot;
use App\Models\PaymentVoucher;
use App\Models\Risk;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\StrategicObjective;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Workplan;
use App\Services\Dashboard\StaffWorkspaceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Fundraising and income register, the Executive Director's overview, and what the Board gets of it. */
class FundingAndPerformanceDashboardsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;
    private User $lead;
    private User $finance;
    private User $staff;
    private StrategicObjective $objective;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-04-12 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        $this->director = $this->person('Dora Director', 'executive-director');
        $this->lead = $this->person('Olga Operations', 'operations-lead');
        $this->finance = $this->person('Fiona Finance', 'finance');
        $this->staff = $this->person('Stella Staff');
        $plan = StrategicPlan::create(['title' => 'Strategic Plan 2027-2029', 'start_year' => 2027, 'end_year' => 2029, 'status' => 'active']);
        $goal = $plan->goals()->create(['code' => 'G1', 'title' => 'Women in tech jobs', 'responsible_user_id' => $this->staff->id]);
        $this->objective = $goal->objectives()->create(['code' => 'O1', 'title' => 'Place graduates', 'responsible_user_id' => $this->staff->id]);
    }

    private function person(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function opportunity(array $over = []): array
    {
        return $over + ['title' => 'Digital skills', 'funder' => 'Acme Foundation', 'type' => 'Grant', 'stage' => 'submitted', 'amount' => 1000000, 'currency' => 'UGX', 'likelihood' => 50];
    }

    private function income(array $over = []): array
    {
        return $over + ['funder' => 'Acme Foundation', 'category' => 'Grant', 'amount' => 600000, 'currency' => 'UGX', 'expected_on' => '2027-03-01', 'restricted' => 1];
    }

    /** Work plans, a verified outcome, risks and money of the first quarter. */
    private function year(): Activity
    {
        $department = Department::create(['name' => 'Delivery', 'code' => 'DLV', 'head_user_id' => $this->lead->id, 'is_active' => true]);
        Employee::updateOrCreate(['user_id' => $this->staff->id], ['employee_number' => 'E-1', 'supervisor_user_id' => $this->lead->id, 'department_id' => $department->id, 'status' => 'active']);
        $base = ['financial_year' => '2027', 'period_type' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'approved'];
        $organization = Workplan::create($base + ['level' => 'organization', 'title' => 'Organization 2027']);
        $organization->activities()->create(['title' => 'Jobs for graduates', 'status' => 'in_progress', 'progress_percent' => 40, 'strategic_objective_id' => $this->objective->id, 'end_date' => '2027-12-31']);
        $plan = Workplan::create($base + ['level' => 'department', 'department_id' => $department->id, 'title' => 'Delivery 2027']);
        $late = $plan->activities()->create(['title' => 'Employer visits', 'status' => 'in_progress', 'progress_percent' => 20, 'responsible_user_id' => $this->staff->id, 'end_date' => '2027-03-20']);
        $indicator = Indicator::create(['name' => 'Women placed in jobs', 'unit_of_measure' => 'women', 'strategic_objective_id' => $this->objective->id, 'status' => 'active']);
        $target = $indicator->targets()->create(['period_type' => 'annual', 'period_label' => '2027', 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'target_numeric' => 200]);
        $indicator->results()->create(['indicator_target_id' => $target->id, 'reporting_period' => '2027 Q1', 'actual_numeric' => 50, 'verification_status' => 'verified']);
        $risk = ['likelihood' => 4, 'impact' => 4, 'plan' => 'Plan', 'review_date' => '2027-06-01', 'owner_user_id' => $this->staff->id];
        Risk::create($risk + ['reference' => 'R1', 'title' => 'Main donor leaves', 'category' => 'Financial']);
        Risk::create($risk + ['reference' => 'R2', 'title' => 'Dispute with Stella Staff', 'category' => 'People & HR']);
        foreach ([['Acme Foundation', 600, '2027-02-01', true], ['Shop sales', 200, '2027-03-01', false], ['Late payer', 5000, '2027-04-05', true]] as [$funder, $amount, $on, $restricted]) {
            IncomeRecord::create(['funder' => $funder, 'category' => 'Grant', 'amount' => $amount, 'expected_on' => $on, 'status' => 'received', 'received_amount' => $amount, 'received_on' => $on, 'restricted' => $restricted]);
        }
        PaymentVoucher::create(['voucher_number' => 'V1', 'payee_name' => 'X', 'payee_type' => 'staff', 'description' => 'x', 'amount' => 300, 'voucher_date' => '2027-02-01', 'status' => 'paid', 'paid_at' => '2027-02-01']);

        return $late;
    }

    private function section(array $overview, string $title): array
    {
        return collect($overview['sections'])->firstWhere('title', $title);
    }

    public function test_an_award_goes_from_pipeline_to_received_income_without_typing_it_twice(): void
    {
        FundingSource::create(['name' => 'Acme Foundation', 'is_active' => true]);
        foreach ([$this->staff, $this->lead, $this->finance] as $user) {
            $this->actingAs($user)->post(route('admin.planning.funding.store'), $this->opportunity())->assertForbidden();
        }
        $this->actingAs($this->staff)->get(route('admin.planning.funding.index'))->assertForbidden();
        $this->actingAs($this->director)->post(route('admin.planning.funding.store'), $this->opportunity(['funder' => 'acme  foundation', 'strategic_objective_id' => $this->objective->id, 'owner_user_id' => $this->staff->id]))->assertSessionHasNoErrors();
        $opportunity = FundingOpportunity::sole();
        $this->assertSame('Acme Foundation', $opportunity->funder);

        // The person leading it updates it, but does not record the decision or see the income.
        $this->actingAs($this->staff)->get(route('admin.planning.funding.index'))->assertOk()->assertSee('Digital skills')->assertDontSee('Add opportunity');
        $this->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['next_step' => 'Call them', 'owner_user_id' => $this->lead->id]))->assertSessionHasNoErrors();
        $this->assertSame(['Call them', $this->staff->id], [$opportunity->fresh()->next_step, $opportunity->fresh()->owner_user_id]);
        $this->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['stage' => 'won', 'awarded_amount' => 1, 'closed_on' => '2027-04-01']))->assertSessionHasErrors('stage');
        $this->get(route('admin.planning.income.index'))->assertForbidden();

        $this->actingAs($this->director)->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['funder' => 'New Fund', 'stage' => 'won']))->assertSessionHasErrors(['awarded_amount', 'closed_on']);
        $this->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['funder' => 'New Fund', 'stage' => 'won', 'awarded_amount' => 900000, 'closed_on' => '2027-02-10']))->assertSessionHasNoErrors();
        $this->assertTrue(FundingSource::where('name', 'New Fund')->exists());
        $this->assertSame(1, UserNotification::where('user_id', $this->finance->id)->where('type', 'fundraising')->count());

        // Finance picks the award; the funder and the currency come with it.
        $this->post(route('admin.planning.income.store'), $this->income())->assertForbidden();
        $this->actingAs($this->finance)->get(route('admin.planning.income.index', ['opportunity' => $opportunity->id]))->assertOk()->assertSee('New Fund: Digital skills');
        $this->post(route('admin.planning.income.store'), ['funding_opportunity_id' => $opportunity->id] + array_diff_key($this->income(), ['funder' => 1, 'currency' => 1]))->assertSessionHasNoErrors();
        $income = IncomeRecord::sole();
        $this->assertSame(['New Fund', 'UGX', 'expected'], [$income->funder, $income->currency, $income->status]);

        // Part of the money comes in; the rest stays expected.
        $step = route('admin.planning.income.step', $income);
        $this->post($step, ['step' => 'receive', 'received_amount' => 400000, 'received_on' => '2027-05-01'])->assertSessionHasErrors('received_on');
        $this->post($step, ['step' => 'receive', 'received_amount' => 400000, 'received_on' => '2027-03-05', 'rest_on' => '2027-06-01'])->assertSessionHasNoErrors();
        $this->post($step, ['step' => 'receive', 'received_amount' => 400000, 'received_on' => '2027-03-05'])->assertStatus(422);
        $this->put(route('admin.planning.income.update', $income), $this->income())->assertStatus(422);
        $this->assertEquals([400000, 200000], IncomeRecord::orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertEquals(400000, IncomeRecord::sum('received_amount'));

        // With money recorded, the award stays an award in the same currency, and a new name follows through.
        $this->actingAs($this->director)->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['stage' => 'lost', 'closed_on' => '2027-04-01']))->assertSessionHasErrors('stage');
        $this->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['stage' => 'won', 'currency' => 'USD', 'awarded_amount' => 900000, 'closed_on' => '2027-02-10']))->assertSessionHasErrors('currency');
        $this->put(route('admin.planning.funding.update', $opportunity), $this->opportunity(['stage' => 'won', 'awarded_amount' => 900000, 'closed_on' => '2027-02-10']))->assertSessionHasNoErrors();
        $this->assertSame(2, IncomeRecord::where('funder', 'Acme Foundation')->count());
        $this->delete(route('admin.planning.funding.destroy', $opportunity))->assertSessionHasErrors('opportunity');

        $this->post(route('admin.planning.income.target'), ['year' => 2027, 'currency' => 'UGX', 'amount' => 800000])->assertSessionHasNoErrors();
        $this->get(route('admin.planning.income.index'))->assertOk()->assertSee('50%')->assertDontSee('Add expected income');
        $this->actingAs($this->finance)->post(route('admin.planning.income.target'), ['year' => 2027, 'currency' => 'UGX', 'amount' => 1])->assertForbidden();
        $this->post($step, ['step' => 'reopen'])->assertSessionHasNoErrors();
        $this->assertSame(['expected', null], [$income->fresh()->status, $income->fresh()->received_amount]);
        foreach (['funding', 'income'] as $page) {
            $this->get(route("admin.planning.{$page}.index", ['export' => 'csv']))->assertOk();
        }
    }

    public function test_the_executive_overview_follows_the_chain_and_exports(): void
    {
        $late = $this->year();
        OperationsRecord::create(['reference' => 'ACT-1', 'kind' => 'action', 'category' => 'Management decision', 'title' => 'Hire a trainer', 'due_date' => '2027-04-01', 'status' => 'in_progress', 'owner_user_id' => $this->staff->id, 'requester_user_id' => $this->director->id]);
        FundingOpportunity::create($this->opportunity(['stage' => 'preparing', 'deadline' => '2027-04-20', 'amount' => 2000000]));
        FundingOpportunity::create($this->opportunity(['amount' => 500, 'currency' => 'USD']));
        IncomeRecord::create($this->income(['expected_on' => '2027-04-01']));
        StaffKpi::create(['employee_id' => $this->staff->employee()->value('id') ?? Employee::where('user_id', $this->staff->id)->value('id'), 'kra' => 'K', 'title' => 'Secret KPI title', 'weight' => 100, 'status' => 'approved']);
        $url = route('admin.executive-dashboard');

        $response = $this->actingAs($this->director)->get($url)->assertOk()
            ->assertSeeInOrder(['Needs my attention', 'Strategic plan progress', '40%', 'Women placed in jobs', 'Overdue deliverables', 'Employer visits', 'Stella Staff', 'Hire a trainer', 'Major risks', 'Dispute with Stella Staff', 'Donor reporting'])->assertDontSee('Secret KPI title');
        $overview = $response->viewData('overview');
        $this->assertEquals(['Women placed in jobs', 'women', 200, 50, 25], $this->section($overview, 'Outcomes')['rows'][0]);
        $this->assertEquals([['UGX', '-', 5800, 600000, 300, 5500, '-', null]], $this->section($overview, 'Income and spending')['rows']);
        $this->assertEquals(['UGX', 3, 86.2, 3.4], $this->section($overview, 'Financial sustainability')['rows'][0]);
        $this->assertEquals([['UGX', 1, 2000000, 1000000, 0, 0, null], ['USD', 1, 500, 250, 0, 0, null]], $this->section($overview, 'Fundraising')['rows']);
        $this->assertSame(['Delivery', 'Approved', 1, 0, 1, 20.0], collect($this->section($overview, 'Departments')['rows'])->firstWhere(0, 'Delivery'));
        $attention = array_column($response->viewData('attention'), 'value', 'label');
        $this->assertSame([2, 1, 1, 1, 1], [$attention['High risks still active'], $attention['Deliverables overdue'], $attention['Management actions overdue'], $attention['Funding deadlines within 14 days'], $attention['Expected income overdue']]);

        $this->get($url.'?report=performance&export=pdf')->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($file, $this->get($url.'?report=performance&export=xlsx')->assertOk()->streamedContent());
        $book = IOFactory::createReader('Xlsx')->load($file);
        unlink($file);
        $this->assertSame('Summary', $book->getSheetNames()[0]);
        $this->assertStringContainsString('Employer visits', json_encode(array_map(fn ($s) => $s->toArray(), $book->getAllSheets())));

        // Readers of the older page keep it, without plans, money or names.
        $reader = $this->person('Rita Reader', 'meal-lead');
        $reader->roles()->first()->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'reports.view')->pluck('id'));
        $this->actingAs($reader)->get($url)->assertOk()->assertDontSee('Needs my attention')->assertDontSee('Employer visits');
        $this->assertStringNotContainsString('Employer visits', $this->get($url.'?report=performance&export=csv')->streamedContent());
        $this->actingAs($this->staff)->get($url)->assertForbidden();
        $late->update(['status' => 'completed']);
        $this->actingAs($this->director)->get($url)->assertDontSee('Overdue deliverables');
    }

    public function test_the_board_gets_an_approved_copy_without_names(): void
    {
        $this->year();
        FundingOpportunity::create($this->opportunity(['stage' => 'won', 'awarded_amount' => 700, 'closed_on' => '2027-02-01']));
        FundingOpportunity::create($this->opportunity(['stage' => 'lost', 'closed_on' => '2027-04-05']));
        $this->actingAs($this->lead)->post(route('admin.operations.snapshots.prepare'), ['year' => 2027, 'quarter' => 1, 'highlights' => 'Good start'])->assertSessionHasNoErrors();
        $snapshot = OperationsSnapshot::sole();
        $this->assertSame(1, array_column(app(StaffWorkspaceService::class)->myWork($this->director), 'value', 'label')['Board report to approve']);

        // Only the first quarter counts, and private risks are a number.
        $this->assertEquals(['UGX', '-', 800, 0, 300, 500, '-', null], $this->section($snapshot->overview, 'Income and spending')['rows'][0]);
        $this->assertEquals(['UGX', 0, 0, 0, 1, 700, 100], $this->section($snapshot->overview, 'Fundraising')['rows'][0]);
        $this->assertSame(['Main donor leaves', '1 risk, details kept by management'], array_column($this->section($snapshot->overview, 'Major risks')['rows'], 0));
        $saved = json_encode($snapshot->overview);
        foreach (['Stella', 'Olga', 'Employer visits', 'http'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $saved);
        }

        $board = $this->person('Bella Board', 'board-member');
        $page = route('admin.operations.board');
        $this->actingAs($board)->get($page)->assertOk()->assertDontSee('Main donor leaves');
        $this->get(route('admin.executive-dashboard'))->assertForbidden();
        $this->get(route('admin.planning.funding.index'))->assertForbidden();
        $this->get(route('admin.planning.income.index'))->assertForbidden();
        $this->actingAs($this->director)->post(route('admin.operations.snapshots.approve', $snapshot))->assertSessionHasNoErrors();

        // Later changes do not reach the approved copy.
        IncomeRecord::query()->update(['received_amount' => 1]);
        $this->actingAs($board)->get($page)->assertOk()->assertSeeInOrder(['Good start', 'Strategic plan progress', '40%', 'Women placed in jobs', 'Main donor leaves', 'details kept by management'])->assertSee('UGX 800')->assertDontSee('Stella Staff')->assertSee('title="Board Dashboard"', false);
        $this->get($page.'?export=pdf')->assertOk();
        $this->assertNotEmpty($this->get($page.'?export=xlsx')->assertOk()->streamedContent());
    }

    public function test_reminders_reach_whoever_has_to_act(): void
    {
        $work = fn (User $user) => array_column(app(StaffWorkspaceService::class)->myWork($user), 'value', 'label');
        Workplan::create(['level' => 'organization', 'title' => 'Organization 2028', 'financial_year' => '2028', 'period_type' => 'annual', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31', 'status' => 'submitted', 'created_by' => $this->lead->id]);
        FundingOpportunity::create($this->opportunity(['stage' => 'preparing', 'deadline' => '2027-04-20', 'owner_user_id' => $this->staff->id]));
        FundingOpportunity::create($this->opportunity(['stage' => 'won', 'awarded_amount' => 5, 'closed_on' => '2027-04-01']));
        IncomeRecord::create($this->income());
        $this->assertSame(1, $work($this->director)['Plans waiting for my approval']);
        $this->assertArrayNotHasKey('Plans waiting for my approval', $work($this->lead));
        $this->assertSame(1, $work($this->staff)['My funding deadlines late or within 14 days']);
        $this->assertSame(2, $work($this->finance)['Income to record or follow up']);
        $this->assertArrayNotHasKey('Income to record or follow up', $work($this->director));
    }
}
