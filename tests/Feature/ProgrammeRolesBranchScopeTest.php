<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Programs Lead and Program Manager work across every branch; a Program Officer
 * manages the participants, enrolments and instructors of their own branches.
 */
class ProgrammeRolesBranchScopeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $kampala;
    private Branch $gulu;
    private Cohort $kampalaCohort;
    private Cohort $guluCohort;
    private Course $course;
    private User $kampalaLearner;
    private User $guluLearner;
    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $programme = Programme::create(['name' => 'Programme', 'code' => 'PRG']);
        $this->kampala = Branch::create(['name' => 'Kampala', 'code' => 'KLA', 'is_active' => true]);
        $this->gulu = Branch::create(['name' => 'Gulu', 'code' => 'GUL', 'is_active' => true]);
        $this->course = Course::create(['title' => 'Digital Skills', 'code' => 'DS', 'programme_id' => $programme->id, 'status' => 'published']);
        $this->kampalaCohort = Cohort::create(['name' => 'Kampala Jan', 'code' => 'KLA-1', 'programme_id' => $programme->id, 'branch_id' => $this->kampala->id, 'status' => 'active']);
        $this->guluCohort = Cohort::create(['name' => 'Gulu Jan', 'code' => 'GUL-1', 'programme_id' => $programme->id, 'branch_id' => $this->gulu->id, 'status' => 'active']);
        $this->course->cohorts()->attach([$this->kampalaCohort->id, $this->guluCohort->id]);

        $this->kampalaLearner = $this->learner('Kampala Learner', $this->kampala, $this->kampalaCohort);
        $this->guluLearner = $this->learner('Gulu Learner', $this->gulu, $this->guluCohort);

        $this->officer = $this->staff('Olive Officer', 'program-officer');
        $this->officer->branches()->attach($this->kampala->id);
    }

    private function learner(string $name, Branch $branch, Cohort $cohort): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'participant', 'status' => 'active']);
        Profile::updateOrCreate(['user_id' => $user->id], ['branch_id' => $branch->id]);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $user->id, 'cohort_id' => $cohort->id, 'status' => 'enrolled']);

        return $user;
    }

    private function staff(string $name, string $role): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    public function test_programme_roles_have_default_permissions_and_descriptions(): void
    {
        $officer = Role::where('slug', 'program-officer')->first();
        $this->assertNotEmpty($officer->description);
        $this->assertTrue($officer->permissions->pluck('slug')->contains('students.edit'));
        $this->assertFalse($officer->permissions->pluck('slug')->contains('reports.view'), 'Org-wide reports are not for branch officers.');

        $lead = Role::where('slug', 'programs-lead')->first();
        $this->assertTrue($lead->permissions->pluck('slug')->contains('programmes.manage'));
        $this->assertTrue(Role::where('slug', 'program-manager')->first()->permissions->pluck('slug')->contains('workplans.approve'));
    }

    public function test_officer_sees_only_participants_at_their_branches(): void
    {
        $this->actingAs($this->officer)->get(route('admin.participants.index'))
            ->assertOk()->assertSee('Kampala Learner')->assertDontSee('Gulu Learner');

        $this->actingAs($this->officer)->get(route('admin.participants.index', ['branch_id' => $this->gulu->id]))->assertForbidden();

        $manager = $this->staff('Mona Manager', 'program-manager');
        $manager->branches()->attach($this->kampala->id); // still organisation-wide
        $this->actingAs($manager)->get(route('admin.participants.index'))
            ->assertOk()->assertSee('Kampala Learner')->assertSee('Gulu Learner');
    }

    public function test_officer_manages_only_their_own_participants_and_cannot_grant_staff_roles(): void
    {
        $this->actingAs($this->officer)->post(route('admin.users.bulk-status'), ['ids' => [$this->kampalaLearner->id, $this->guluLearner->id], 'status' => 'suspended'])->assertRedirect();
        $this->assertSame('suspended', $this->kampalaLearner->fresh()->status);
        $this->assertSame('active', $this->guluLearner->fresh()->status);

        $this->actingAs($this->officer)->put(route('admin.users.update', $this->guluLearner), [
            'name' => 'Renamed', 'email' => $this->guluLearner->email, 'user_type' => 'participant', 'status' => 'active',
        ])->assertForbidden();

        $admin = Role::where('slug', 'administrator')->first();
        $this->actingAs($this->officer)->put(route('admin.users.update', $this->kampalaLearner), [
            'name' => 'Kampala Learner', 'email' => $this->kampalaLearner->email, 'user_type' => 'staff', 'status' => 'active', 'roles' => [$admin->id],
        ])->assertSessionHasErrors('user_type');
        $this->assertSame('participant', $this->kampalaLearner->fresh()->user_type);

        // Officers cannot touch staff accounts or move people to another branch.
        $this->actingAs($this->officer)->put(route('admin.users.update', $this->officer), [
            'name' => 'Olive Officer', 'email' => $this->officer->email, 'user_type' => 'staff', 'status' => 'active', 'roles' => [$admin->id],
        ])->assertForbidden();
        $this->assertFalse($this->officer->fresh()->hasRole('administrator'));
        $this->actingAs($this->officer)->post(route('admin.users.bulk-branch'), ['ids' => [$this->kampalaLearner->id], 'branch_id' => $this->gulu->id])->assertForbidden();
    }

    public function test_officer_enrolments_are_limited_to_their_branches(): void
    {
        $guluEnrolment = Enrolment::where('user_id', $this->guluLearner->id)->first();
        $kampalaEnrolment = Enrolment::where('user_id', $this->kampalaLearner->id)->first();

        $this->actingAs($this->officer)->get(route('admin.elearning.enrolments.index'))
            ->assertOk()->assertSee('Kampala Learner')->assertDontSee('Gulu Learner');

        $this->actingAs($this->officer)->put(route('admin.elearning.enrolments.update', $guluEnrolment), ['status' => 'withdrawn'])->assertForbidden();
        $this->actingAs($this->officer)->put(route('admin.elearning.enrolments.update', $kampalaEnrolment), ['status' => 'in_progress', 'cohort_id' => $this->guluCohort->id])->assertForbidden();
        $this->actingAs($this->officer)->put(route('admin.elearning.enrolments.update', $kampalaEnrolment), ['status' => 'in_progress', 'cohort_id' => $this->kampalaCohort->id])->assertRedirect();
        $this->assertSame('in_progress', $kampalaEnrolment->fresh()->status);

        $this->actingAs($this->officer)->delete(route('admin.elearning.enrolments.bulk-destroy'), ['ids' => [$guluEnrolment->id]]);
        $this->assertDatabaseHas('enrolments', ['id' => $guluEnrolment->id]);
    }

    public function test_officer_bulk_enrolment_only_reaches_their_participants_and_cohorts(): void
    {
        $other = Course::create(['title' => 'Business Basics', 'code' => 'BB', 'status' => 'published']);
        $other->cohorts()->attach([$this->kampalaCohort->id, $this->guluCohort->id]);

        $this->actingAs($this->officer)->get(route('admin.elearning.bulk-enrolment.create'))
            ->assertOk()->assertSee('Kampala Learner')->assertDontSee('Gulu Learner');

        $this->actingAs($this->officer)->post(route('admin.elearning.bulk-enrolment.enroll-selected'), [
            'course_id' => $other->id, 'cohort_id' => $this->guluCohort->id, 'user_ids' => [$this->kampalaLearner->id],
        ])->assertForbidden();

        $this->actingAs($this->officer)->post(route('admin.elearning.bulk-enrolment.enroll-selected'), [
            'course_id' => $other->id, 'cohort_id' => '', 'user_ids' => [$this->kampalaLearner->id, $this->guluLearner->id],
        ])->assertRedirect();
        $this->assertDatabaseHas('enrolments', ['course_id' => $other->id, 'user_id' => $this->kampalaLearner->id]);
        $this->assertDatabaseMissing('enrolments', ['course_id' => $other->id, 'user_id' => $this->guluLearner->id]);
    }

    public function test_branch_oversight_shows_instructor_activity_for_the_officers_branches(): void
    {
        $instructor = User::factory()->create(['name' => 'Ivy Instructor', 'user_type' => 'staff', 'status' => 'active']);
        $instructor->roles()->attach(Role::where('slug', 'instructor')->first());
        $instructor->branches()->attach($this->kampala->id);
        $this->course->instructors()->attach($instructor->id, ['is_lead' => false]);

        $this->actingAs($this->officer)->get(route('admin.branch-oversight.index'))
            ->assertOk()->assertSee('Kampala')->assertDontSee('Gulu Jan');
        $this->actingAs($this->officer)->get(route('admin.branch-oversight.index', ['branch_id' => $this->kampala->id]))
            ->assertOk()->assertSee('Ivy Instructor')->assertSee('Digital Skills')->assertSee('Kampala Jan');
        $this->actingAs($this->officer)->get(route('admin.branch-oversight.index', ['branch_id' => $this->gulu->id]))->assertForbidden();

        $lead = $this->staff('Lee Lead', 'programs-lead');
        $this->actingAs($lead)->get(route('admin.branch-oversight.index', ['branch_id' => $this->gulu->id]))->assertOk()->assertSee('Gulu Jan');

        $plain = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->actingAs($plain)->get(route('admin.branch-oversight.index'))->assertForbidden();
    }

    public function test_roles_page_search_matches_permissions_and_shows_collapsible_cards(): void
    {
        $super = $this->staff('Root', 'super-administrator');

        $this->actingAs($super)->get(route('admin.roles.index', ['search' => 'programmes.manage']))
            ->assertOk()->assertSee('Programs Lead')->assertDontSee('IT Assistant')
            ->assertSee('data-rp-search', false)->assertSee('data-rp-expand', false)->assertSee('data-rp-collapse', false);

        $this->assertGreaterThan(0, Permission::count());
    }
}
