<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\EventRegistration;
use App\Models\EventReminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EventAutomaticRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Staff whose role has the calendar permission. */
    private function eventManager(): User
    {
        $role = \App\Models\Role::firstOrCreate(['slug' => 'program-officer'], ['name' => 'Program Officer']);
        $role->permissions()->syncWithoutDetaching([\App\Models\Permission::firstOrCreate(['slug' => 'calendar.manage'], ['name' => 'Calendar Manage', 'module' => 'calendar'])->id]);
        $user = $this->user('Grace Staff', 'staff');
        $user->roles()->attach($role);

        return $user;
    }

    private function user(string $name, string $type): User
    {
        return User::factory()->create(['name' => $name, 'user_type' => $type, 'status' => 'active', 'email_verified_at' => now()]);
    }

    private function event(array $attributes = []): Event
    {
        return Event::create($attributes + [
            'title' => 'Career Fair', 'event_type' => 'career_fair', 'starts_at' => now()->addHours(20),
            'delivery_mode' => 'physical', 'venue' => 'Innovation Hub', 'is_published' => true, 'registration_required' => true,
        ]);
    }

    public function test_new_events_get_default_one_day_and_one_hour_reminders(): void
    {
        $this->actingAs($this->eventManager())->post(route('admin.events.store'), [
            'title' => 'Workshop', 'event_type' => 'workshop', 'starts_at' => now()->addWeek()->format('Y-m-d H:i'), 'delivery_mode' => 'physical',
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([1440, 60], EventReminder::pluck('minutes_before')->all());
        $this->get(route('admin.events.view', Event::firstOrFail()))->assertOk()->assertSee('Automatic Reminders')->assertSee('1 day before');
    }

    public function test_due_reminder_reaches_registered_and_invited_people_once(): void
    {
        $staff = $this->user('Grace Staff', 'staff');
        $registered = $this->user('Amina', 'participant');
        $invitedParticipant = $this->user('Naki', 'participant');
        $invitedStaff = $this->user('Peter Staff', 'staff');
        $stranger = $this->user('Joan', 'participant');

        $event = $this->event();
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $registered->id, 'status' => 'registered', 'registered_at' => now()->subDays(3)]);
        foreach ([$invitedParticipant, $invitedStaff] as $person) {
            EventInvitation::create(['event_id' => $event->id, 'user_id' => $person->id, 'invited_by' => $staff->id]);
        }
        EventInvitation::query()->update(['created_at' => now()->subDays(2)]);
        app(\App\Services\EventReminderService::class)->ensureDefaults($event);

        // 20 hours out: the 1-day reminder is due (even though its exact minute passed), the 1-hour one is not.
        $this->artisan('events:send-reminders')->assertSuccessful();

        foreach ([$registered, $invitedParticipant, $invitedStaff] as $person) {
            $this->assertDatabaseHas('user_notifications', ['user_id' => $person->id, 'type' => 'event_reminder']);
            Mail::assertSent(SystemMail::class, fn ($mail) => $mail->hasTo($person->email));
        }
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $stranger->id, 'type' => 'event_reminder']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $invitedStaff->id, 'action_url' => route('admin.events.view', $event)]);
        $this->assertStringContainsString('have not registered yet',
            \App\Models\UserNotification::where('user_id', $invitedParticipant->id)->value('message'));
        $this->assertStringNotContainsString('have not registered yet',
            \App\Models\UserNotification::where('user_id', $registered->id)->value('message'));

        // Running again sends nothing new.
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertSame(3, \App\Models\UserNotification::where('type', 'event_reminder')->count());
    }

    public function test_only_the_most_imminent_reminder_is_sent_and_late_joiners_skip_earlier_ones(): void
    {
        $early = $this->user('Amina', 'participant');
        $late = $this->user('Naki', 'participant');
        $event = $this->event(['starts_at' => now()->addMinutes(30)]);
        app(\App\Services\EventReminderService::class)->ensureDefaults($event);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $early->id, 'status' => 'registered', 'registered_at' => now()->subDays(2)]);
        // Registered 10 minutes ago, after the 1-hour reminder fell due.
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $late->id, 'status' => 'registered', 'registered_at' => now()->subMinutes(10)]);

        $this->artisan('events:send-reminders')->assertSuccessful();

        $notices = \App\Models\UserNotification::where('type', 'event_reminder')->get();
        $this->assertCount(1, $notices);
        $this->assertSame($early->id, (int) $notices->first()->user_id);
        $this->assertSame(EventReminder::where('minutes_before', 60)->value('id'), $notices->first()->data['reminder_id']);
    }

    public function test_unpublished_events_remind_invitees_and_past_events_are_skipped(): void
    {
        $invitee = $this->user('Peter Staff', 'staff');
        $draft = $this->event(['is_published' => false]);
        EventInvitation::create(['event_id' => $draft->id, 'user_id' => $invitee->id]);
        EventInvitation::query()->update(['created_at' => now()->subDays(2)]);
        $past = $this->event(['title' => 'Old', 'starts_at' => now()->subHour()]);
        EventRegistration::create(['event_id' => $past->id, 'user_id' => $this->user('Amina', 'participant')->id, 'status' => 'registered', 'registered_at' => now()->subDays(2)]);
        foreach ([$draft, $past] as $event) {
            app(\App\Services\EventReminderService::class)->ensureDefaults($event);
        }

        $this->artisan('events:send-reminders')->assertSuccessful();

        $this->assertSame(1, \App\Models\UserNotification::where('type', 'event_reminder')->count());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $invitee->id, 'type' => 'event_reminder']);
    }

    public function test_staff_can_add_and_remove_reminders_from_the_event_page(): void
    {
        $event = $this->event();
        $this->actingAs($this->eventManager())
            ->post(route('admin.events.reminders.store', $event), ['preset' => 'custom', 'custom_value' => 30, 'custom_unit' => 'minutes', 'delivery_method' => 'system'])
            ->assertRedirect(route('admin.events.view', $event).'#settings');
        $reminder = EventReminder::where('minutes_before', 30)->firstOrFail();

        $this->get(route('admin.events.view', $event))->assertSee('30 minutes before');
        $this->delete(route('admin.events.reminders.destroy', [$event, $reminder]))->assertRedirect();
        $this->assertDatabaseMissing('event_reminders', ['id' => $reminder->id]);
    }

    public function test_only_staff_with_the_calendar_permission_change_events(): void
    {
        $event = $this->event();
        $form = ['title' => 'Changed', 'event_type' => 'workshop', 'starts_at' => now()->addWeek()->format('Y-m-d H:i'), 'delivery_mode' => 'physical'];
        $guest = $this->user('Amina', 'participant');
        $invitation = EventInvitation::create(['event_id' => $event->id, 'user_id' => $guest->id, 'invited_by' => $guest->id]);
        $reminder = EventReminder::create(['event_id' => $event->id, 'minutes_before' => 45, 'delivery_method' => 'system', 'is_active' => true]);
        $running = [
            ['post', route('admin.events.invitations.store', $event), ['invitee_ids' => [$guest->id]]],
            ['delete', route('admin.events.invitations.destroy', [$event, $invitation]), []],
            ['post', route('admin.events.appreciation.send', $event), ['user_ids' => [$guest->id], 'title' => 'Hi', 'message' => 'Hi']],
            ['post', route('admin.events.reminders.store', $event), ['preset' => '1_day', 'delivery_method' => 'system']],
            ['delete', route('admin.events.reminders.destroy', [$event, $reminder]), []],
            ['post', route('admin.events.evaluation-settings', $event), []],
        ];

        // Other staff see the event and its attendance, without any way to change it.
        $colleague = $this->user('Peter Staff', 'staff');
        $this->actingAs($colleague);
        $this->post(route('admin.events.store'), $form)->assertForbidden();
        $this->put(route('admin.events.update', $event), $form)->assertForbidden();
        $this->delete(route('admin.events.destroy', $event))->assertForbidden();
        $this->delete(route('admin.events.bulk-destroy'), ['ids' => [$event->id]])->assertForbidden();
        foreach ($running as [$method, $url, $data]) {
            $this->$method($url, $data)->assertForbidden();
        }
        $this->assertSame('Career Fair', $event->fresh()->title);
        $this->assertModelExists($invitation);
        $this->get(route('admin.events.index'))->assertOk()->assertSee('Career Fair')->assertDontSee('Add Event')->assertDontSee('editEvent'.$event->id)->assertDontSee('Delete Selected');
        $this->get(route('admin.events.view', $event))->assertOk()->assertSee('Amina')->assertDontSee('Send Invitations')->assertDontSee('Send Appreciation')->assertDontSee('Automatic Reminders');
        $this->get(route('admin.events.attendance', $event))->assertOk();

        // Staff assigned to the event run it, but do not edit or delete it.
        $event->staff()->attach($colleague->id);
        $this->get(route('admin.events.view', $event))->assertOk()->assertSee('Send Invitations')->assertSee('Automatic Reminders');
        $this->post(route('admin.events.reminders.store', $event), ['preset' => '2_days', 'delivery_method' => 'system'])->assertRedirect();
        $this->delete(route('admin.events.destroy', $event))->assertForbidden();

        $this->actingAs($this->eventManager());
        $this->get(route('admin.events.index'))->assertSee('Add Event')->assertSee('editEvent'.$event->id);
        $this->put(route('admin.events.update', $event), $form)->assertSessionHasNoErrors();
        $this->assertSame('Changed', $event->fresh()->title);
        $this->delete(route('admin.events.destroy', $event))->assertRedirect();
        $this->assertSoftDeleted($event);
    }

    public function test_the_communications_lead_is_given_event_access_once(): void
    {
        $lead = $this->user('Carol Comms', 'staff');
        $role = \App\Models\Role::firstOrCreate(['slug' => 'communications-lead'], ['name' => 'Communications Lead']);
        $role->permissions()->detach();
        $lead->roles()->attach($role);
        $this->actingAs($lead)->delete(route('admin.events.destroy', $this->event()))->assertForbidden();

        $migration = require database_path('migrations/2026_12_31_000024_grant_calendar_permission_to_communications_lead.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['calendar.manage'], $role->permissions()->pluck('slug')->all());
        $this->actingAs($lead->fresh())->get(route('admin.events.index'))->assertOk()->assertSee('Add Event');
        $this->delete(route('admin.events.destroy', Event::firstOrFail()))->assertRedirect();
    }
}
