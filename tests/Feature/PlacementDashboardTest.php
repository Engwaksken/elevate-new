<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Jobs & Placement dashboard: what it shows and who may open it. */
class PlacementDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 08:00:00');
        $this->seed(RolePermissionSeeder::class);
    }

    private function user(string $name, ?string $role = null, string $type = 'staff'): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => $type, 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function application(int $jobId, string $name, string $status): int
    {
        return DB::table('job_applications')->insertGetId(['job_id' => $jobId, 'user_id' => $this->user($name, null, 'participant')->id,
            'status' => $status, 'applied_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_placement_officer_sees_the_pipeline_interviews_and_closing_jobs(): void
    {
        $officer = $this->user('Placement Officer', 'placement-officer');
        $employer = DB::table('employers')->insertGetId(['owner_user_id' => $this->user('Acme Owner', null, 'employer')->id, 'company_name' => 'Acme Uganda', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employers')->insert(['owner_user_id' => $this->user('New Owner', null, 'employer')->id, 'company_name' => 'Newco', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $job = DB::table('jobs')->insertGetId(['employer_id' => $employer, 'title' => 'Sales Associate', 'status' => 'published', 'positions' => 5, 'application_deadline' => '2026-12-22', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->application($job, 'Grace Applicant', 'submitted');
        $this->application($job, 'Ruth Placed', 'hired');
        $interviewing = $this->application($job, 'Mary Interview', 'interview');
        DB::table('job_interviews')->insert(['job_application_id' => $interviewing, 'scheduled_at' => '2026-12-18 10:00:00', 'venue' => 'Acme office', 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($officer)->get(route('admin.placement.dashboard'))->assertOk()
            ->assertSee('Placement dashboard')->assertSee('Mary Interview')->assertSee('Acme office')
            ->assertSee('Sales Associate')->assertSee('Few applicants')->assertSee('Acme Uganda')
            ->assertSeeInOrder(['New', 'Under review', 'Shortlisted', 'Interview', 'Offer', 'Placed'])
            ->assertSee(route('admin.jobs.employers.index'), false);
        // The role can now open the job pages the dashboard links to.
        $this->get(route('admin.jobs.index'))->assertOk();
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.placement.dashboard'), false)->assertSee('Placement Dashboard');
    }

    public function test_leads_open_it_and_other_staff_do_not(): void
    {
        foreach (['career-coach', 'programs-lead', 'operations-lead', 'executive-director', 'administrator'] as $role) {
            $this->actingAs($this->user(ucfirst($role), $role))->get(route('admin.placement.dashboard'))->assertOk();
        }
        $this->actingAs($this->user('Hr Person', 'hr'))->get(route('admin.placement.dashboard'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Placement Dashboard');
        $this->actingAs($this->user('Learner', null, 'participant'))->get(route('admin.placement.dashboard'))->assertStatus(403);
    }
}
