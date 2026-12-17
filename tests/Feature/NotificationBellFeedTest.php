<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationBellFeedTest extends TestCase
{
    use RefreshDatabase;

    private function note(User $user, array $attributes = []): UserNotification
    {
        return UserNotification::create($attributes + ['user_id' => $user->id, 'type' => 'general', 'title' => 'Hello', 'message' => 'Body']);
    }

    public function test_feed_returns_the_unread_count_and_latest_notifications_for_the_bell(): void
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        foreach (range(1, 7) as $i) {
            $this->note($user, ['title' => "Old $i"]);
        }
        $this->note($user, ['title' => 'Already read', 'read_at' => now()]);
        $new = $this->note($user, ['title' => 'Leave approved', 'action_url' => '/staff/leave']);
        $this->note($other, ['title' => 'Not mine']);

        $this->actingAs($user)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('unread', 8)
            ->assertJsonPath('read_all_url', route('notifications.read-all'))
            ->assertJsonCount(8, 'items')
            ->assertJsonPath('items.0.title', 'Leave approved')
            ->assertJsonPath('items.0.url', '/staff/leave')
            ->assertJsonPath('items.0.read', false)
            ->assertJsonPath('items.0.read_url', route('notifications.read', $new))
            ->assertJsonPath('items.1.title', 'Already read')
            ->assertJsonPath('items.1.read', true);
    }

    public function test_pages_have_a_bell_to_open_notifications_from(): void
    {
        foreach (['staff' => 'admin.dashboard', 'participant' => 'notifications.index'] as $type => $route) {
            $user = User::factory()->create(['user_type' => $type, 'status' => 'active', 'email_verified_at' => now()]);
            $this->actingAs($user)->get(route($route))->assertOk()->assertSee('data-notification-bell', false);
        }
    }

    public function test_participants_do_not_get_hidden_types_and_pages_carry_the_feed_tag(): void
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'email_verified_at' => now()]);
        $hidden = UserNotification::participantHiddenTypes()[0] ?? null;
        if ($hidden) {
            $this->note($user, ['type' => $hidden, 'title' => 'Hidden kind']);
        }
        $this->note($user, ['title' => 'Course update']);

        $this->actingAs($user)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'Course update');

        $this->get(route('notifications.index'))->assertOk()
            ->assertSee('<meta name="eh-notification-feed" content="'.route('notifications.feed').'"', false);
    }

    public function test_several_notifications_are_marked_read_together(): void
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        [$a, $b, $c] = [$this->note($user), $this->note($user), $this->note($user)];
        $read = $this->note($user, ['read_at' => now()->subDay()]);
        $notMine = $this->note($other);

        $page = $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Select all unread on this page');
        $this->assertSame(3, substr_count($page->getContent(), 'name="ids[]"'));

        $this->patch(route('notifications.read-selected'), ['ids' => [$a->id, $b->id, $notMine->id]])
            ->assertSessionHas('success', '2 notifications marked as read.');
        $this->assertNotNull($a->fresh()->read_at);
        $this->assertNotNull($b->fresh()->read_at);
        $this->assertNull($c->fresh()->read_at);
        $this->assertNull($notMine->fresh()->read_at);

        $this->patch(route('notifications.read-selected'))->assertSessionHasErrors('ids');
        $this->patch(route('notifications.read-selected'), ['ids' => [$c->id]]);
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('Select all unread on this page');
    }

    public function test_emptying_the_last_unread_page_goes_to_the_new_last_page(): void
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach (range(1, 10) as $i) {
            $this->note($user);
        }

        $this->actingAs($user)->get(route('notifications.index', ['status' => 'unread', 'per_page' => 10, 'page' => 2]))
            ->assertRedirect(route('notifications.index', ['status' => 'unread', 'per_page' => 10, 'page' => 1]));
    }

    public function test_guests_cannot_read_the_feed(): void
    {
        $this->getJson(route('notifications.feed'))->assertUnauthorized();
    }
}
