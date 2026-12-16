<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Staff only see notifications sent to them, personally or because of their role. */
class NotificationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string ...$roles): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::whereIn('slug', $roles)->pluck('id'));

        return $user;
    }

    private function withPermission(string ...$slugs): User
    {
        $user = $this->staff();
        $role = Role::create(['name' => 'R'.$user->id, 'slug' => 'r-'.$user->id]);
        $role->permissions()->attach(\App\Models\Permission::whereIn('slug', $slugs)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function notice(User $user, string $title, array $attributes = []): UserNotification
    {
        return UserNotification::create(['user_id' => $user->id, 'type' => 'task', 'title' => $title, 'message' => 'Body', ...$attributes]);
    }

    public function test_staff_with_report_access_only_see_their_own(): void
    {
        $viewer = $this->withPermission('reports.view');
        $other = $this->staff();
        $this->notice($viewer, 'My own task');
        $theirs = $this->notice($other, 'Secret of a colleague');

        $this->actingAs($viewer)->get(route('admin.notifications.index'))->assertRedirect(route('notifications.index'));
        $this->get(route('notifications.index'))->assertOk()->assertSee('My own task')->assertDontSee('Secret of a colleague')
            ->assertDontSee(route('admin.notifications.index').'"', false);
        $this->post(route('admin.notifications.bulk-action'), ['ids' => [$theirs->id], 'action' => 'mark_read'])->assertForbidden();
        $this->patch(route('notifications.read', $theirs))->assertForbidden();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_senders_see_only_what_they_sent_and_administrators_see_all(): void
    {
        $sender = $this->withPermission('notifications.send');
        $other = $this->staff();
        $this->notice($other, 'Sent by me', ['data' => ['sent_by' => $sender->id]]);
        $this->notice($other, 'Private task');

        $this->actingAs($sender)->get(route('admin.notifications.index'))->assertOk()->assertSee('Sent by me')->assertDontSee('Private task');
        $this->actingAs($this->staff('super-administrator'))->get(route('admin.notifications.index'))->assertOk()->assertSee('Sent by me')->assertSee('Private task');
    }

    public function test_role_and_personal_notifications_are_labelled_and_filtered(): void
    {
        $admin = $this->staff('super-administrator');
        $member = $this->staff('finance');
        $role = Role::where('slug', 'finance')->sole();
        $this->actingAs($admin)->post(route('admin.notifications.send'), ['title' => 'Budget week', 'message' => 'x', 'role_ids' => [$role->id]])->assertSessionHasNoErrors();
        $this->post(route('admin.notifications.send'), ['title' => 'Just for you', 'message' => 'x', 'user_ids' => [$member->id]])->assertSessionHasNoErrors();

        $this->actingAs($member)->get(route('notifications.index'))->assertOk()->assertSee('Budget week')->assertSee('Just for you')->assertSee('For your role: '.$role->name);
        $this->get(route('notifications.index', ['audience' => 'role']))->assertSee('Budget week')->assertDontSee('Just for you');
        $this->get(route('notifications.index', ['audience' => 'personal']))->assertDontSee('Budget week')->assertSee('Just for you');
    }

    public function test_open_is_only_offered_for_pages_the_person_may_use(): void
    {
        $staff = $this->staff();
        $blocked = $this->notice($staff, 'Blocked', ['action_url' => route('admin.payroll.index')]);
        $this->actingAs($staff)->get(route('notifications.index'))->assertOk()->assertDontSee('>Open<', false)->assertSee('Mark read');
        $this->from(route('notifications.index'))->patch(route('notifications.read', $blocked))->assertRedirect(route('notifications.index'));
        $this->assertNotNull($blocked->fresh()->read_at);

        $open = $this->notice($staff, 'Allowed', ['action_url' => route('staff.evaluations.index')]);
        $this->get(route('notifications.index'))->assertSee('>Open<', false);
        $this->patch(route('notifications.read', $open))->assertRedirect(route('staff.evaluations.index'));
    }
}
