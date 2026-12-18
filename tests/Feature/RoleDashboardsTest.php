<?php

namespace Tests\Feature;

use App\Models\CleaningCheck;
use App\Models\CleaningTask;
use App\Models\Role;
use App\Models\SafeguardingCase;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The Communications, Safeguarding and Office care dashboards, and who may open each. */
class RoleDashboardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 08:00:00'); // a Wednesday
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
    }

    private function staff(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    public function test_the_communications_lead_has_a_dashboard_others_do_not(): void
    {
        DB::table('events')->insert(['title' => 'Open day', 'starts_at' => '2026-12-20 10:00:00', 'is_published' => false, 'capacity' => 40, 'created_at' => now(), 'updated_at' => now()]);
        $lead = $this->staff('Comms Lead', 'communications-lead');
        $this->actingAs($lead)->get(route('admin.communications.dashboard'))->assertOk()->assertSee('Communications dashboard')->assertSee('Open day')->assertSee('Not published');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.communications.dashboard'), false)
            ->assertSeeInOrder(['Communications &amp; safeguarding', 'Communications Dashboard'], false)->assertDontSee('Safeguarding Dashboard');
        foreach (['operations-lead', 'programs-lead', 'executive-director', 'administrator'] as $role) {
            $this->actingAs($this->staff(ucfirst($role), $role))->get(route('admin.communications.dashboard'))->assertOk();
        }
        $this->actingAs($this->staff('Someone Else'))->get(route('admin.communications.dashboard'))->assertForbidden();
        $this->actingAs($this->staff('Hr Person', 'hr'))->get(route('admin.communications.dashboard'))->assertForbidden();
    }

    public function test_any_staff_member_reports_a_concern_and_only_the_safeguarding_team_reads_it(): void
    {
        $officer = $this->staff('Safe Officer', 'safeguarding-officer');
        $reporter = $this->staff('Asha Staff');
        $hr = $this->staff('Hr Person', 'hr');

        $this->actingAs($reporter)->get(route('admin.safeguarding.report'))->assertOk()->assertSee('Safe Officer');
        $this->post(route('admin.safeguarding.store'), ['category' => 'Child protection', 'about' => 'Child (under 18)', 'details' => 'short', 'risk_level' => 'High'])->assertSessionHasErrors('details');
        $this->post(route('admin.safeguarding.store'), ['category' => 'Child protection', 'about' => 'Child (under 18)', 'affected_name' => 'Jane Child', 'details' => 'A trainer was seen shouting at a child.', 'risk_level' => 'High'])
            ->assertSessionHas('success');
        $case = SafeguardingCase::sole();
        $this->assertSame(['SG-2026-0001', 'reported', '2026-12-18'], [$case->reference, $case->status, $case->next_review_date->toDateString()]);
        // Encrypted at rest; the notification does not carry the details.
        $this->assertStringNotContainsString('shouting', (string) DB::table('safeguarding_cases')->value('details'));
        $note = UserNotification::where('user_id', $officer->id)->where('type', 'safeguarding')->sole();
        $this->assertStringNotContainsString('shouting', $note->title.' '.$note->message);
        $this->assertSame(0, UserNotification::where('user_id', $hr->id)->count());
        // Leads and administrators open the cases but are not told of each concern.
        $ops = $this->staff('Ops Lead', 'operations-lead');
        $programs = $this->staff('Programs Lead', 'programs-lead');
        $admin = $this->staff('Admin Person', 'administrator');
        foreach ([$ops, $programs, $admin] as $lead) {
            $this->assertSame(0, UserNotification::where('user_id', $lead->id)->count());
            $this->actingAs($lead)->get(route('admin.safeguarding.dashboard'))->assertOk()->assertSee('SG-2026-0001');
            $this->get(route('admin.safeguarding.cases.show', $case))->assertOk()->assertSee('A trainer was seen shouting at a child.');
        }
        $this->actingAs($reporter);

        // The reporter sees the status only.
        $this->get(route('admin.safeguarding.report'))->assertSee('SG-2026-0001')->assertSee('Reported');
        $this->actingAs($hr)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Safeguarding Dashboard')->assertSee('Report a Safeguarding Concern');
        foreach ([$reporter, $hr] as $user) {
            $this->actingAs($user)->get(route('admin.safeguarding.dashboard'))->assertForbidden();
            $this->get(route('admin.safeguarding.cases.show', $case))->assertForbidden();
            $this->put(route('admin.safeguarding.cases.update', $case), ['status' => 'closed', 'risk_level' => 'Low', 'outcome' => 'x'])->assertForbidden();
        }

        $this->actingAs($officer)->get(route('admin.dashboard'))->assertOk()->assertSeeInOrder(['Safeguarding Dashboard', 'Safeguarding Cases']);
        $this->get(route('admin.safeguarding.dashboard'))->assertOk()->assertSee('SG-2026-0001')->assertSee('Child protection');
        $this->get(route('admin.safeguarding.cases.show', $case))->assertOk()->assertSee('A trainer was seen shouting at a child.')->assertSee('Jane Child');
        $this->get(route('admin.safeguarding.cases.index', ['search' => '0001']))->assertOk()->assertSee('SG-2026-0001');
        $this->put(route('admin.safeguarding.cases.update', $case), ['status' => 'referred', 'risk_level' => 'High', 'next_review_date' => '2026-12-20'])->assertSessionHasErrors('referred_to');
        $this->put(route('admin.safeguarding.cases.update', $case), ['status' => 'closed', 'risk_level' => 'High'])->assertSessionHasErrors('outcome');
        $this->put(route('admin.safeguarding.cases.update', $case), ['status' => 'referred', 'risk_level' => 'High', 'referred_to' => 'Probation office', 'next_review_date' => '2026-12-20', 'handler_user_id' => $officer->id, 'note' => 'Called the parent.'])->assertSessionHasNoErrors();
        $this->put(route('admin.safeguarding.cases.update', $case), ['status' => 'closed', 'risk_level' => 'Medium', 'outcome' => 'Trainer retrained and warned.'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(['closed', null], [$case->status, $case->next_review_date]);
        $this->assertNotNull($case->closed_at);
        $this->assertSame(3, $case->notes()->count());
        $this->get(route('admin.safeguarding.cases.show', $case))->assertSee('Called the parent.');
    }

    public function test_concerns_go_to_administrators_when_nobody_handles_safeguarding(): void
    {
        $admin = $this->staff('Admin Person', 'administrator');
        $this->actingAs($this->staff('Asha Staff'))->post(route('admin.safeguarding.store'), ['category' => 'Neglect', 'about' => 'Participant', 'details' => 'Participant came hungry every day.', 'risk_level' => 'Medium']);
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'safeguarding')->count());
        $this->actingAs($admin)->get(route('admin.safeguarding.dashboard'))->assertOk();
    }

    public function test_office_assistants_work_the_checklist_and_managers_set_the_schedule(): void
    {
        $cleaner = $this->staff('Clean Person', 'office-assistant');
        $other = $this->staff('Other Cleaner', 'office-assistant');
        $lead = $this->staff('Lead Operations', 'operations-lead');

        $this->actingAs($cleaner)->post(route('admin.office-care.tasks.store'), ['area' => 'Reception', 'task' => 'Mop', 'days' => [3]])->assertForbidden();
        $this->actingAs($lead)->get(route('admin.office-care.index'))->assertOk()->assertSee('Add a cleaning task')->assertSee('Clean Person');
        $this->post(route('admin.office-care.tasks.store'), ['area' => 'Reception', 'task' => 'Mop the floor', 'days' => []])->assertSessionHasErrors('days');
        $this->post(route('admin.office-care.tasks.store'), ['area' => 'Reception', 'task' => 'Mop the floor', 'days' => [1, 2, 3, 4, 5], 'assigned_user_id' => $cleaner->id])->assertSessionHasNoErrors();
        $this->post(route('admin.office-care.tasks.store'), ['area' => 'Kitchen', 'task' => 'Wash cups', 'days' => [3]])->assertSessionHasNoErrors();
        $this->post(route('admin.office-care.tasks.store'), ['area' => 'Boardroom', 'task' => 'Wipe tables', 'days' => [3], 'assigned_user_id' => $other->id])->assertSessionHasNoErrors();
        $this->post(route('admin.office-care.tasks.store'), ['area' => 'Store', 'task' => 'Sort shelves', 'days' => [6]])->assertSessionHasNoErrors();
        [$mop, $cups, $tables, $shelves] = CleaningTask::orderBy('id')->get()->all();
        $this->assertSame('Mon to Fri', $mop->daysLabel());

        // The cleaner sees their own and unassigned jobs due today.
        $this->actingAs($cleaner)->get(route('admin.office-care.index'))->assertOk()->assertSee('Mop the floor')->assertSee('Wash cups')->assertDontSee('Wipe tables')->assertDontSee('Sort shelves')->assertDontSee('Add a cleaning task');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.office-care.index'), false);
        $this->post(route('admin.office-care.check', $tables), ['status' => 'done'])->assertForbidden();
        $this->post(route('admin.office-care.check', $shelves), ['status' => 'done'])->assertStatus(422);
        $this->post(route('admin.office-care.check', $mop), ['status' => 'skipped'])->assertSessionHasErrors('note');
        $this->post(route('admin.office-care.check', $mop), ['status' => 'done'])->assertSessionHasNoErrors();
        $this->post(route('admin.office-care.check', $cups), ['status' => 'skipped', 'note' => 'No soap'])->assertSessionHasNoErrors();
        $this->assertSame(2, CleaningCheck::count());
        $this->get(route('admin.office-care.index'))->assertSee('Done by Clean Person')->assertSee('No soap')->assertSee('1 of 2');
        $this->post(route('admin.office-care.check', $cups), ['status' => 'undo']);
        $this->assertSame(1, CleaningCheck::count());

        // Seven days to today: the mop is due 5 times, the others once each; one job is done.
        $this->actingAs($lead)->get(route('admin.office-care.index'))->assertOk()->assertSee('1 of 8 jobs')->assertSee('1 of 5');
        $this->post(route('admin.office-care.tasks.toggle', $mop))->assertSessionHasNoErrors();
        $this->assertFalse($mop->refresh()->is_active);
        $this->put(route('admin.office-care.tasks.update', $cups), ['area' => 'Kitchen', 'task' => 'Wash all cups', 'days' => [3, 5]])->assertSessionHasNoErrors();
        $this->assertSame(['Wash all cups', '3,5'], [$cups->refresh()->task, $cups->days]);
        $this->actingAs($this->staff('Not Cleaner'))->get(route('admin.office-care.index'))->assertForbidden();
    }
}
