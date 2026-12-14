<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationPopupFeedTest extends TestCase
{
    use RefreshDatabase;

    private function note(User $user, array $attributes = []): UserNotification
    {
        return UserNotification::create($attributes + ['user_id' => $user->id, 'type' => 'general', 'title' => 'Hello', 'message' => 'Body']);
    }

    public function test_feed_returns_recent_unread_then_only_newer_ones(): void
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        $old = $this->note($user, ['title' => 'Old one']);
        $old->forceFill(['created_at' => now()->subDays(3)])->save();
        $read = $this->note($user, ['title' => 'Already read', 'read_at' => now()]);
        $new = $this->note($user, ['title' => 'Leave approved', 'action_url' => '/staff/leave']);
        $this->note($other, ['title' => 'Not mine']);

        $this->actingAs($user)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonPath('latest_id', $new->id)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Leave approved')
            ->assertJsonPath('items.0.url', '/staff/leave')
            ->assertJsonPath('items.0.read_url', route('notifications.read', $new));

        $newer = $this->note($user, ['title' => 'Task assigned']);
        $this->getJson(route('notifications.feed', ['after' => $new->id]))->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $newer->id)
            ->assertJsonPath('unread', 3);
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

    public function test_guests_cannot_read_the_feed(): void
    {
        $this->getJson(route('notifications.feed'))->assertUnauthorized();
    }
}
