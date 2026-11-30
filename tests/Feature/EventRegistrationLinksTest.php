<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventRegistration;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Each event's registration and check-in links (QR codes): guests and signed-in
 * users register and check in, and staff see the links and who used them.
 */
class EventRegistrationLinksTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->admin->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));
        $this->event = Event::create(['title' => 'Career Fair', 'event_type' => 'career_fair', 'starts_at' => now()->addMinutes(10), 'delivery_mode' => 'physical', 'is_published' => false, 'capacity' => 3]);
    }

    private function joinUrl(): string
    {
        return route('events.join', [$this->event, $this->event->registration_token]);
    }

    private function checkinUrl(): string
    {
        return route('events.checkin', [$this->event, $this->event->checkin_token]);
    }

    public function test_every_event_gets_links_and_the_page_shows_them_with_qr_codes(): void
    {
        $this->assertNotNull($this->event->registration_token);
        $this->assertNotNull($this->event->checkin_token);

        // Events from before automatic tokens get them when the page is opened.
        DB::table('events')->where('id', $this->event->id)->update(['checkin_token' => null, 'registration_token' => null]);

        $page = $this->actingAs($this->admin)->get(route('admin.events.view', $this->event))->assertOk();
        $this->event->refresh();
        $this->assertNotNull($this->event->registration_token);
        $page->assertSee($this->joinUrl(), false)->assertSee($this->checkinUrl(), false)->assertSee('<svg', false);

        $this->actingAs($this->admin)->get(route('admin.events.qr', [$this->event, 'register']))
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($this->admin)->get(route('admin.events.qr-poster', [$this->event, 'checkin']))
            ->assertOk()->assertSee('Scan to check in');
    }

    public function test_guest_registers_through_the_link_and_checks_in_with_their_email(): void
    {
        $this->get($this->joinUrl())->assertOk()->assertSee('Career Fair');
        $this->get(route('events.join', [$this->event, 'wrong-token']))->assertNotFound();

        $this->post(route('events.join.store', [$this->event, $this->event->registration_token]), [
            'name' => 'Amina Guest', 'email' => 'Amina@Example.com', 'phone' => '+256 772 123456', 'organisation' => 'Kampala Hub',
        ])->assertRedirect($this->joinUrl())->assertSessionHas('success');

        $registration = EventRegistration::sole();
        $this->assertNull($registration->user_id);
        $this->assertSame('amina@example.com', $registration->guest_email);
        $this->assertSame('link', $registration->source);

        // Registering again updates the same registration.
        $this->post(route('events.join.store', [$this->event, $this->event->registration_token]), ['name' => 'Amina G.', 'email' => 'amina@example.com']);
        $this->assertSame(1, EventRegistration::count());

        // Check in by phone in another format.
        $this->flushSession();
        $this->get($this->checkinUrl())->assertOk()->assertSee('Record your attendance');
        $this->post(route('events.checkin.store', [$this->event, $this->event->checkin_token]), ['phone' => '0772123456'])
            ->assertSessionHas('success');

        $record = EventAttendanceRecord::sole();
        $this->assertSame($registration->id, (int) $record->event_registration_id);
        $this->assertSame('present', $record->attendance_status);
        $this->assertSame('qr', $record->check_in_method);

        $stats = $this->actingAs($this->admin)->get(route('admin.events.view', $this->event))
            ->assertSee('Amina G.')
            ->viewData('linkStats');
        $this->assertSame(['via_link' => 1, 'walk_ins' => 0, 'guests' => 1, 'qr_checkins' => 1], $stats);
    }

    public function test_unregistered_guest_checks_in_as_a_walk_in_and_late_arrivals_are_marked_late(): void
    {
        $this->event->update(['starts_at' => now()->subHour()]);

        $this->post(route('events.checkin.store', [$this->event, $this->event->checkin_token]), ['email' => 'walkin@example.com'])
            ->assertSessionHasErrors('name');
        $this->assertSame(0, EventRegistration::count());

        $this->post(route('events.checkin.store', [$this->event, $this->event->checkin_token]), ['email' => 'walkin@example.com', 'name' => 'Walk In'])
            ->assertSessionHas('success');

        $this->assertSame('walk_in', EventRegistration::sole()->source);
        $this->assertSame('late', EventAttendanceRecord::sole()->attendance_status);
    }

    public function test_signed_in_user_is_checked_in_by_scanning_and_account_emails_must_sign_in(): void
    {
        $member = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'email' => 'member@example.com']);

        // A guest cannot use an account's email.
        $this->post(route('events.join.store', [$this->event, $this->event->registration_token]), ['name' => 'X', 'email' => 'MEMBER@example.com'])
            ->assertSessionHasErrors('email');
        $this->post(route('events.checkin.store', [$this->event, $this->event->checkin_token]), ['email' => 'member@example.com'])
            ->assertSessionHasErrors('email');

        $this->actingAs($member)->post(route('events.join.store', [$this->event, $this->event->registration_token]))->assertSessionHas('success');
        $this->assertSame((int) $member->id, (int) EventRegistration::sole()->user_id);

        $this->actingAs($member)->get($this->checkinUrl())->assertOk()->assertSee('You are checked in');
        $this->assertSame((int) $member->id, (int) EventAttendanceRecord::sole()->user_id);
    }

    public function test_check_in_is_closed_outside_the_event_window_and_capacity_is_respected(): void
    {
        $this->event->update(['starts_at' => now()->addDays(2)]);
        $this->get($this->checkinUrl())->assertOk()->assertSee('Check-in is open from 3 hours before');
        $this->post(route('events.checkin.store', [$this->event, $this->event->checkin_token]), ['email' => 'a@example.com', 'name' => 'A'])
            ->assertSessionHas('error');
        $this->assertSame(0, EventAttendanceRecord::count());

        foreach (['a', 'b', 'c'] as $who) {
            $this->post(route('events.join.store', [$this->event, $this->event->registration_token]), ['name' => strtoupper($who), 'email' => "{$who}@example.com"]);
        }
        $this->post(route('events.join.store', [$this->event, $this->event->registration_token]), ['name' => 'D', 'email' => 'd@example.com'])
            ->assertSessionHas('error');
        $this->assertSame(3, EventRegistration::count());
    }

    public function test_new_link_stops_the_old_one_working(): void
    {
        $old = $this->event->registration_token;

        $this->actingAs($this->admin)->post(route('admin.events.links.regenerate', $this->event), ['type' => 'register'])->assertRedirect();
        $this->assertNotSame($old, $this->event->fresh()->registration_token);

        auth()->logout();
        $this->get(route('events.join', [$this->event, $old]))->assertNotFound();
        $this->get(route('events.join', [$this->event, $this->event->fresh()->registration_token]))->assertOk();

        // Staff not assigned to the event cannot change its links.
        $staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->actingAs($staff)->post(route('admin.events.links.regenerate', $this->event), ['type' => 'both'])->assertForbidden();
    }
}
