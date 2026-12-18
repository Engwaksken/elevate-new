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

/** Weekly staff meetings on chosen days, and meetings that lock the calendars of the people invited. */
class RecurringMeetingTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;
    private User $asha;
    private User $ben;
    private AdministrationEntry $board;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 08:00:00'); // a Wednesday
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        $this->lead = $this->staff('Lead Operations', 'operations-lead');
        $this->asha = $this->staff('Asha Staff');
        $this->ben = $this->staff('Ben Staff');
        $this->board = AdministrationEntry::create(['register' => 'meeting_rooms', 'title' => 'Boardroom', 'category' => 'Meeting room', 'status' => 'Available', 'data' => ['capacity' => '12']]);
    }

    private function staff(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function meeting(array $over = []): array
    {
        return $over + ['title' => 'Team check-in', 'type' => 'Department', 'starts_at' => '2026-12-17T09:00', 'ends_at' => '2026-12-17T10:00', 'venue' => 'Office',
            'chair_user_id' => $this->lead->id, 'secretary_user_id' => $this->asha->id, 'attendee_ids' => [$this->asha->id, $this->ben->id]];
    }

    public function test_a_weekly_meeting_is_made_on_the_chosen_days_only(): void
    {
        $this->actingAs($this->lead)->get(route('admin.meetings.index'))->assertOk()->assertSee('Repeat every week on these days');
        // Mon and Thu from Thu 17 Dec to Thu 31 Dec: 17, 21, 24, 28, 31.
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['1', '4'], 'repeat_until' => '2026-12-31', 'room_id' => $this->board->id]))
            ->assertSessionHasNoErrors()->assertSessionHas('success', '5 meetings scheduled and staff invited.');
        $meetings = StaffMeeting::orderBy('starts_at')->get();
        $this->assertSame(['2026-12-17 09:00', '2026-12-21 09:00', '2026-12-24 09:00', '2026-12-28 09:00', '2026-12-31 09:00'], $meetings->map(fn ($m) => $m->starts_at->format('Y-m-d H:i'))->all());
        $this->assertSame(['10:00'], $meetings->map(fn ($m) => $m->ends_at->format('H:i'))->unique()->values()->all());
        $this->assertCount(1, $meetings->pluck('series_id')->unique());
        $this->assertSame('Every Mon and Thu until 31 Dec 2026', $meetings->first()->repeatLabel());
        $this->assertSame(5, RoomBooking::active()->count());
        $this->assertSame(3, $meetings->last()->attendees()->count());
        // One invitation for the whole series, not one per date.
        $this->assertSame(1, UserNotification::where('type', 'staff_meeting')->where('user_id', $this->asha->id)->count());
        $this->get(route('admin.meetings.show', $meetings->first()))->assertOk()->assertSee('Every Mon and Thu')->assertSee('Cancel this and later')->assertSee('Mon 21 Dec 2026');
    }

    public function test_repeats_are_checked(): void
    {
        $this->actingAs($this->lead);
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1']))->assertSessionHasErrors(['repeat_days', 'repeat_until']);
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['6'], 'repeat_until' => '2026-12-18']))->assertSessionHasErrors('repeat_days');
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['1'], 'repeat_until' => '2028-01-01']))->assertSessionHasErrors('repeat_until');
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['1'], 'repeat_until' => '2026-12-01']))->assertSessionHasErrors('repeat_until');
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['1'], 'repeat_until' => '2026-12-31', 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T10:00']))->assertSessionHasErrors('starts_at');
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['1', '2', '3', '4', '5', '6', '7'], 'repeat_until' => '2027-12-01']))->assertSessionHasErrors('repeat_until');
        $this->assertSame(0, StaffMeeting::count());
        // A room clash on any date saves none of them.
        RoomBooking::create(['room_id' => $this->board->id, 'title' => 'Taken', 'starts_at' => '2026-12-24 09:30', 'ends_at' => '2026-12-24 10:30', 'booked_by' => $this->ben->id]);
        $this->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['4'], 'repeat_until' => '2026-12-31', 'room_id' => $this->board->id]))->assertSessionHasErrors('room_id');
        $this->assertStringContainsString('Thu 24 Dec', session('errors')->first('room_id'));
        $this->assertSame(0, StaffMeeting::count());
    }

    public function test_this_and_later_meetings_change_and_cancel_together(): void
    {
        $this->actingAs($this->lead)->post(route('admin.meetings.store'), $this->meeting(['repeats' => '1', 'repeat_days' => ['4'], 'repeat_until' => '2027-01-14']));
        [$first, $second, $third, $fourth, $fifth] = StaffMeeting::orderBy('starts_at')->get()->all();

        // Only this one.
        $this->put(route('admin.meetings.update', $second), $this->meeting(['scope' => 'one', 'title' => 'Moved', 'starts_at' => '2026-12-24T11:00', 'ends_at' => '2026-12-24T12:00']))->assertSessionHasNoErrors();
        $this->assertSame(['Moved', '11:00', 'Team check-in', '09:00'], [$second->refresh()->title, $second->starts_at->format('H:i'), $third->refresh()->title, $third->starts_at->format('H:i')]);

        // This and later: later dates keep their day and take the new time.
        $this->put(route('admin.meetings.update', $third), $this->meeting(['scope' => 'following', 'title' => 'Weekly', 'starts_at' => '2026-12-31T14:00', 'ends_at' => '2026-12-31T15:30', 'attendee_ids' => [$this->asha->id]]))
            ->assertSessionHas('success', '3 meetings updated.');
        $this->assertSame(['Weekly', '2027-01-07 14:00', '15:30'], [$fourth->refresh()->title, $fourth->starts_at->format('Y-m-d H:i'), $fourth->ends_at->format('H:i')]);
        $this->assertSame(['Team check-in', 'Moved'], [$first->refresh()->title, $second->refresh()->title]);
        $this->assertFalse($fifth->refresh()->attendees()->where('users.id', $this->ben->id)->exists());
        $this->assertTrue($first->attendees()->where('users.id', $this->ben->id)->exists());

        // Repeats cannot be changed afterwards.
        $this->put(route('admin.meetings.update', $first), $this->meeting(['repeats' => '1']))->assertSessionHasErrors('repeats');

        $this->post(route('admin.meetings.cancel', $fourth), ['scope' => 'following'])->assertSessionHas('success', '2 meetings cancelled.');
        $this->assertSame([false, false, false, true, true], collect([$first, $second, $third, $fourth, $fifth])->map(fn ($m) => $m->refresh()->cancelled_at !== null)->all());
    }

    public function test_a_locked_meeting_keeps_the_time_of_the_people_invited(): void
    {
        $this->actingAs($this->lead)->post(route('admin.meetings.store'), $this->meeting(['locks_calendar' => '1', 'repeats' => '1', 'repeat_days' => ['1', '4'], 'repeat_until' => '2026-12-31']))->assertSessionHasNoErrors();
        $this->assertTrue(StaffMeeting::first()->locks_calendar);

        // Ben is held on Mon 21 Dec, 09:00 to 10:00.
        $dee = $this->staff('Dee Staff');
        $other = ['title' => 'Planning', 'starts_at' => '2026-12-21T09:30', 'ends_at' => '2026-12-21T10:30', 'chair_user_id' => $dee->id, 'secretary_user_id' => $dee->id, 'attendee_ids' => [$this->ben->id]];
        $this->post(route('admin.meetings.store'), $this->meeting($other))->assertSessionHasErrors('attendee_ids');
        $this->assertStringContainsString('Ben Staff', session('errors')->first('attendee_ids'));
        $this->assertStringContainsString('locks their calendar', session('errors')->first('attendee_ids'));
        // Touching times, other people and days off the pattern are fine.
        $this->post(route('admin.meetings.store'), $this->meeting(['starts_at' => '2026-12-21T10:00', 'ends_at' => '2026-12-21T11:00'] + $other))->assertSessionHasNoErrors();
        $this->post(route('admin.meetings.store'), $this->meeting(['attendee_ids' => [$this->staff('Cara Staff')->id]] + $other))->assertSessionHasNoErrors();
        $this->post(route('admin.meetings.store'), $this->meeting(['starts_at' => '2026-12-22T09:30', 'ends_at' => '2026-12-22T10:30'] + $other))->assertSessionHasNoErrors();
        // A meeting without an end holds an hour.
        $this->post(route('admin.meetings.store'), $this->meeting(['starts_at' => '2026-12-24T08:30', 'ends_at' => null] + $other))->assertSessionHasErrors('attendee_ids');

        // Changing the locked meeting itself does not clash with itself.
        $locked = StaffMeeting::where('locks_calendar', true)->orderBy('starts_at')->first();
        $this->put(route('admin.meetings.update', $locked), $this->meeting(['locks_calendar' => '1', 'agenda' => 'Updates']))->assertSessionHasNoErrors();

        // It shows as locked on Ben's calendar.
        $this->actingAs($this->ben)->get(route('calendar.index', ['month' => '2026-12']))->assertOk()->assertSee('Locked: Team check-in');
    }

    public function test_a_locked_meeting_also_holds_leave_room_bookings_and_appointments(): void
    {
        // Ben is held on Mon 21 and Thu 24 Dec, 09:00 to 10:00.
        $this->actingAs($this->lead)->post(route('admin.meetings.store'), $this->meeting(['locks_calendar' => '1', 'repeats' => '1', 'repeat_days' => ['1', '4'], 'repeat_until' => '2026-12-24']))->assertSessionHasNoErrors();

        // Leave over a locked day is refused, sick leave is not, other days are fine.
        $annual = \App\Models\LeaveType::updateOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual Leave', 'default_days' => 21, 'requires_attachment' => false, 'is_active' => true]);
        $sick = \App\Models\LeaveType::updateOrCreate(['code' => 'SICK'], ['name' => 'Sick Leave', 'default_days' => 30, 'requires_attachment' => false, 'is_active' => true]);
        \App\Models\Employee::create(['user_id' => $this->ben->id, 'employee_number' => 'EMP-1', 'supervisor_user_id' => $this->lead->id]);
        $this->actingAs($this->ben)->post(route('hr.leave.store'), ['leave_type_id' => $annual->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-22'])->assertSessionHasErrors('start_date');
        $this->assertStringContainsString('Team check-in', session('errors')->first('start_date'));
        $this->post(route('hr.leave.store'), ['leave_type_id' => $annual->id, 'start_date' => '2026-12-22', 'end_date' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->post(route('hr.leave.store'), ['leave_type_id' => $sick->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-24'])->assertSessionHasNoErrors();

        // Ben cannot book a room for himself during it.
        $this->post(route('admin.rooms.store'), ['room_id' => $this->board->id, 'title' => 'Calls', 'starts_at' => '2026-12-21T09:30', 'ends_at' => '2026-12-21T10:30'])->assertSessionHasErrors('starts_at');
        $this->post(route('admin.rooms.store'), ['room_id' => $this->board->id, 'title' => 'Calls', 'starts_at' => '2026-12-21T10:00', 'ends_at' => '2026-12-21T11:00'])->assertSessionHasNoErrors();

        // Participants cannot book Ben then, and are not told why; Ben cannot approve it either.
        $this->ben->roles()->attach(Role::firstOrCreate(['slug' => 'instructor'], ['name' => 'Instructor']));
        $course = \App\Models\Course::create(['title' => 'Web Basics', 'status' => 'published']);
        $this->ben->instructedCourses()->attach($course);
        $learner = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        \App\Models\Enrolment::create(['user_id' => $learner->id, 'course_id' => $course->id, 'status' => 'enrolled']);
        $payload = ['instructor_user_id' => $this->ben->id, 'course_id' => $course->id, 'date' => '2026-12-21', 'start_time' => '09:15', 'duration_minutes' => 30, 'mode' => 'online', 'topic' => 'Help'];
        $this->actingAs($learner)->post(route('appointments.store'), $payload)->assertSessionHasErrors('date');
        $this->assertStringNotContainsString('Team check-in', session('errors')->first('date'));
        $this->post(route('appointments.store'), ['start_time' => '10:00'] + $payload)->assertSessionHasNoErrors();
        $pending = \App\Models\InstructorAppointment::create(['participant_user_id' => $learner->id, 'instructor_user_id' => $this->ben->id, 'course_id' => $course->id, 'starts_at' => '2026-12-24 09:00:00', 'ends_at' => '2026-12-24 09:30:00', 'duration_minutes' => 30, 'mode' => 'online', 'topic' => 'Old request', 'status' => 'pending']);
        $this->actingAs($this->ben)->post(route('instructor.appointments.approve', $pending))->assertSessionHasErrors('appointment');
        $this->assertStringContainsString('locks your calendar', session('errors')->first('appointment'));
    }

    public function test_people_on_approved_leave_are_only_invited_when_the_organiser_says_so(): void
    {
        $type = \App\Models\LeaveType::updateOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual Leave', 'default_days' => 21, 'is_active' => true]);
        $employee = \App\Models\Employee::create(['user_id' => $this->ben->id, 'employee_number' => 'EMP-1']);
        \App\Models\LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-23', 'days_requested' => 3, 'status' => 'hr_approved']);
        \App\Models\LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'days_requested' => 1, 'status' => 'pending']);

        $this->actingAs($this->lead);
        $series = ['repeats' => '1', 'repeat_days' => ['1', '4'], 'repeat_until' => '2026-12-31'];
        $this->post(route('admin.meetings.store'), $this->meeting($series))->assertSessionHasErrors('on_leave');
        $this->assertSame('Ben Staff (Mon 21 Dec) is on approved leave then. Leave them out, or tick "Invite them anyway".', session('errors')->first('on_leave'));
        $this->assertSame(0, StaffMeeting::count());
        $this->get(route('admin.meetings.index'))->assertSee('Invite them anyway');

        // Off those days, or ticked, it goes through. Pending leave does not count.
        $this->post(route('admin.meetings.store'), $this->meeting(['starts_at' => '2026-12-28T09:00', 'ends_at' => '2026-12-28T10:00']))->assertSessionHasNoErrors();
        $this->post(route('admin.meetings.store'), $this->meeting($series + ['invite_on_leave' => '1']))->assertSessionHasNoErrors();

        // Editing keeps working for people already invited; moving into the leave checks again.
        $single = StaffMeeting::whereNull('series_id')->sole();
        $this->put(route('admin.meetings.update', $single), $this->meeting(['starts_at' => '2026-12-28T09:00', 'ends_at' => '2026-12-28T10:00', 'agenda' => 'Plans']))->assertSessionHasNoErrors();
        $this->put(route('admin.meetings.update', $single), $this->meeting(['starts_at' => '2026-12-22T09:00', 'ends_at' => '2026-12-22T10:00']))->assertSessionHasErrors('on_leave');
        $this->put(route('admin.meetings.update', $single), $this->meeting(['starts_at' => '2026-12-22T09:00', 'ends_at' => '2026-12-22T10:00', 'invite_on_leave' => '1']))->assertSessionHasNoErrors();
    }
}
