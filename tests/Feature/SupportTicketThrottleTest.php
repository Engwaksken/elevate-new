<?php

namespace Tests\Feature;

use App\Models\ItSupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Ticket submissions have their own limit, shared by the website, staff workspace and API. */
class SupportTicketThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const TICKET = ['subject' => 'Cannot print', 'description' => 'The printer is offline.', 'category' => 'hardware', 'priority' => 'low'];

    public static function ticketRoutes(): array
    {
        return [
            'website' => ['participant.support-tickets.store'],
            'staff workspace' => ['staff.support.store'],
            'API' => ['api.v1.it-support.tickets.store'],
        ];
    }

    private function staff(): User
    {
        return User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
    }

    #[DataProvider('ticketRoutes')]
    public function test_other_throttled_requests_do_not_block_a_ticket(string $route): void
    {
        $user = $this->staff();
        $this->actingAs($user);

        foreach (range(1, 15) as $i) {
            $this->getJson(route('notifications.feed'))->assertOk();
        }

        $this->assertNotSame(429, $this->post(route($route), self::TICKET)->status());
        $this->assertSame(1, ItSupportTicket::where('requester_id', $user->id)->count());
    }

    public function test_the_ticket_limit_is_shared_across_the_website_and_staff_workspace(): void
    {
        $this->actingAs($this->staff());

        foreach (range(1, 5) as $i) {
            $this->post(route('staff.support.store'), self::TICKET)->assertRedirect();
            $this->post(route('participant.support-tickets.store'), self::TICKET)->assertRedirect();
        }

        $this->post(route('staff.support.store'), self::TICKET)->assertTooManyRequests();
    }
}
