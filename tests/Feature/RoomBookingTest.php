<?php

namespace Tests\Feature;

use App\Models\AdministrationEntry;
use App\Models\Role;
use App\Models\RoomBooking;
use App\Models\StaffMeeting;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Meeting room booking by staff and through the staff meeting form. */
class RoomBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;
    private User $asha;
    private User $ben;
    private AdministrationEntry $board;
    private AdministrationEntry $small;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 08:00:00');
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        $this->lead = $this->staff('Lead Operations', 'operations-lead');
        $this->asha = $this->staff('Asha Staff');
        $this->ben = $this->staff('Ben Staff');
        $this->board = $this->room('Boardroom', 12);
        $this->small = $this->room('Small room', 4);
    }

    private function staff(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function room(string $title, int $capacity): AdministrationEntry
    {
        return AdministrationEntry::create(['register' => 'meeting_rooms', 'title' => $title, 'category' => 'Meeting room', 'status' => 'Available', 'data' => ['capacity' => (string) $capacity]]);
    }

    private function book(array $over = [])
    {
        return $this->post(route('admin.rooms.store'), $over + ['room_id' => $this->board->id, 'title' => 'Interviews', 'starts_at' => '2026-12-16T10:00', 'ends_at' => '2026-12-16T11:00']);
    }

    private function meeting(array $over = []): array
    {
        return $over + ['title' => 'Budget talk', 'type' => 'Management', 'starts_at' => '2026-12-17T10:00', 'ends_at' => '2026-12-17T11:30', 'room_id' => $this->board->id, 'chair_user_id' => $this->lead->id, 'secretary_user_id' => $this->asha->id, 'attendee_ids' => [$this->asha->id]];
    }

    public function test_a_room_is_never_booked_twice_for_the_same_time(): void
    {
        $this->actingAs($this->asha);
        $this->book()->assertSessionHasNoErrors();
        $this->actingAs($this->ben);
        foreach ([['10:30', '11:30'], ['09:30', '10:01'], ['10:15', '10:45'], ['09:00', '12:00']] as [$from, $to]) {
            $this->book(['starts_at' => "2026-12-16T{$from}", 'ends_at' => "2026-12-16T{$to}"])->assertSessionHasErrors('room_id');
        }
        $this->assertStringContainsString('by Asha Staff. Free at that time: Small room.', session('errors')->first('room_id'));
        $this->book(['starts_at' => '2026-12-16T11:00', 'ends_at' => '2026-12-16T12:00'])->assertSessionHasNoErrors();
        $this->book(['room_id' => $this->small->id])->assertSessionHasNoErrors();
        $this->assertSame(3, RoomBooking::count());
        $this->get(route('admin.rooms.index'))->assertOk()->assertSee('Interviews')->assertSee('Free now')->assertDontSee('room-cancel-'.RoomBooking::first()->id, false);
        $this->get(route('admin.rooms.index', ['date' => 'nonsense', 'who' => 'mine', 'room' => $this->small->id]))->assertOk();
        $this->get(route('admin.rooms.index', ['export' => 'csv']))->assertOk();
    }

    public function test_bookings_are_checked_and_repeat_all_or_nothing(): void
    {
        $this->actingAs($this->asha);
        $this->book(['starts_at' => '2026-12-16T07:00'])->assertSessionHasErrors('starts_at');
        $this->book(['ends_at' => '2026-12-16T10:00'])->assertSessionHasErrors('ends_at');
        $this->book(['ends_at' => '2027-01-16T10:00'])->assertSessionHasErrors('ends_at');
        $this->book(['people' => 13])->assertSessionHasErrors('people');
        $this->small->update(['status' => 'Not available']);
        $this->book(['room_id' => $this->small->id])->assertSessionHasErrors('room_id');
        $building = AdministrationEntry::create(['register' => 'buildings', 'title' => 'House', 'status' => 'In use']);
        $this->book(['room_id' => $building->id])->assertSessionHasErrors('room_id');

        $this->book(['starts_at' => '2026-12-30T10:30', 'ends_at' => '2026-12-30T11:30'])->assertSessionHasNoErrors();
        $this->book(['weeks' => 3])->assertSessionHasErrors('room_id');
        $this->assertSame(1, RoomBooking::count());
        $this->book(['weeks' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-16 10:00', '2026-12-23 10:00', '2026-12-30 10:30'], RoomBooking::orderBy('starts_at')->get()->map(fn ($b) => $b->starts_at->format('Y-m-d H:i'))->all());
    }

    public function test_only_the_booker_or_a_manager_changes_or_cancels(): void
    {
        $this->actingAs($this->asha)->get(route('admin.rooms.index'))->assertOk();
        $this->book();
        $booking = RoomBooking::sole();
        $change = ['room_id' => $this->board->id, 'title' => 'Interviews', 'starts_at' => '2026-12-16T10:30', 'ends_at' => '2026-12-16T11:30'];
        $this->actingAs($this->ben)->put(route('admin.rooms.update', $booking), $change)->assertForbidden();
        $this->post(route('admin.rooms.cancel', $booking))->assertForbidden();
        // Moving a booking does not clash with itself.
        $this->actingAs($this->asha)->get(route('admin.rooms.index', ['edit' => $booking->id]))->assertOk()->assertSee('Change booking');
        $this->put(route('admin.rooms.update', $booking), $change)->assertSessionHasNoErrors();
        $this->assertSame('10:30', $booking->refresh()->starts_at->format('H:i'));
        $this->actingAs($this->lead)->post(route('admin.rooms.cancel', $booking))->assertSessionHasErrors('cancel_reason');
        $this->post(route('admin.rooms.cancel', $booking), ['cancel_reason' => 'Board visit'])->assertSessionHasNoErrors();
        $this->assertSame(1, UserNotification::where('type', 'room_booking')->where('user_id', $this->asha->id)->count());
        $this->book()->assertSessionHasNoErrors(); // free again
        $this->delete(route('admin.administration.registers.destroy', $this->board))->assertSessionHas('error');
        $this->assertModelExists($this->board);
    }

    public function test_a_staff_meeting_books_moves_and_frees_its_room(): void
    {
        $this->actingAs($this->lead)->get(route('admin.meetings.index'))->assertOk()->assertSee('Small room');
        $this->post(route('admin.meetings.store'), $this->meeting(['ends_at' => null]))->assertSessionHasErrors('ends_at');
        $this->post(route('admin.meetings.store'), $this->meeting())->assertSessionHasNoErrors();
        $meeting = StaffMeeting::sole();
        $booking = RoomBooking::sole();
        $this->assertSame(['Boardroom', $this->board->id], [$meeting->venue, (int) $booking->room_id]);
        $this->post(route('admin.rooms.cancel', $booking), ['cancel_reason' => 'x'])->assertForbidden();

        // A clash saves neither the meeting nor the invitations.
        $this->post(route('admin.meetings.store'), $this->meeting(['title' => 'Clash']))->assertSessionHasErrors('room_id');
        $this->assertSame(1, StaffMeeting::count());

        // Ben is not invited: the room shows as taken, without the subject.
        $this->actingAs($this->ben)->get(route('admin.rooms.index', ['date' => '2026-12-17']))->assertOk()->assertSee('Staff meeting')->assertDontSee('Budget talk');
        $this->actingAs($this->asha)->get(route('admin.rooms.index', ['date' => '2026-12-17']))->assertSee('Budget talk');

        $this->actingAs($this->lead)->get(route('admin.meetings.show', $meeting))->assertOk();
        $this->put(route('admin.meetings.update', $meeting), $this->meeting(['room_id' => $this->small->id, 'venue' => 'Boardroom', 'starts_at' => '2026-12-17T14:00', 'ends_at' => '2026-12-17T15:00']))->assertSessionHasNoErrors();
        $this->assertSame(['Small room', $this->small->id, '14:00'], [$meeting->refresh()->venue, (int) $booking->refresh()->room_id, $booking->starts_at->format('H:i')]);
        $this->post(route('admin.meetings.cancel', $meeting));
        $this->assertNotNull($booking->refresh()->cancelled_at);

        // Without a room the old one is freed; recording a past meeting books nothing.
        $this->post(route('admin.meetings.store'), $this->meeting(['title' => 'Second']));
        $second = StaffMeeting::where('title', 'Second')->sole();
        $this->put(route('admin.meetings.update', $second), $this->meeting(['title' => 'Second', 'room_id' => null, 'venue' => 'Garden']))->assertSessionHasNoErrors();
        $this->assertSame(0, RoomBooking::active()->count());
        $this->post(route('admin.meetings.store'), $this->meeting(['title' => 'Held', 'starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-10T11:00']))->assertSessionHasNoErrors();
        $this->assertSame(0, RoomBooking::active()->count());
        $this->assertSame('Boardroom', StaffMeeting::where('title', 'Held')->value('venue'));
    }

    public function test_board_members_and_participants_do_not_book_rooms(): void
    {
        $this->actingAs($this->staff('Board Person', 'board-member'))->get(route('admin.rooms.index'))->assertForbidden();
        $this->book()->assertForbidden();
    }
}
