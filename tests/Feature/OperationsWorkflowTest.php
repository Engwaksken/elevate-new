<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\OperationsRecord;
use App\Models\OperationsSnapshot;
use App\Models\Role;
use App\Models\StaffMeeting;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\Operations\OperationsKpiService;
use App\Support\DashboardAreas;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Staff meetings, operations records, escalation, and the daily, management and Board levels. */
class OperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;
    private User $director;
    private User $asha;
    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00'); // a Wednesday
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        Storage::fake('local');
        $this->lead = $this->staff('Lead Operations', 'operations-lead');
        $this->director = $this->staff('Dora Director', 'executive-director');
        $this->asha = $this->staff('Asha Staff');
        $this->ben = $this->staff('Ben Staff');
    }

    private function staff(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function submit(array $over = [])
    {
        return $this->post(route('admin.operations.records.store'), $over + ['kind' => 'admin', 'category' => 'Facilities', 'title' => 'Broken door', 'priority' => 'normal', 'due_date' => today()->addWeek()->toDateString()]);
    }

    private function act(OperationsRecord $record, string $action, array $data = [])
    {
        return $this->post(route('admin.operations.records.act', $record), ['action' => $action] + $data);
    }

    private function record(array $over = []): OperationsRecord
    {
        return OperationsRecord::create($over + ['reference' => OperationsRecord::nextReference($over['kind'] ?? 'admin'), 'kind' => 'admin', 'category' => 'Facilities', 'title' => 'Work', 'due_date' => today()->addWeek(),
            'status' => 'in_progress', 'owner_user_id' => $this->asha->id, 'requester_user_id' => $this->ben->id]);
    }

    private function told(User $user, string $type = 'operations_record'): int
    {
        return UserNotification::where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_a_travel_request_is_approved_done_and_checked_by_different_people(): void
    {
        $this->actingAs($this->asha);
        $this->submit(['category' => 'Travel', 'title' => 'Gulu visit'])->assertSessionHasErrors(['destination', 'travel_from', 'travel_to']);
        $this->submit(['category' => 'Travel', 'title' => 'Gulu visit', 'destination' => 'Gulu', 'travel_from' => '2026-12-20', 'travel_to' => '2026-12-22', 'estimated_cost' => 300000, 'owner_user_id' => $this->asha->id])->assertSessionHasNoErrors();
        $record = OperationsRecord::sole();
        $this->assertSame(['ADM-2026-0001', 'submitted', true, null], [$record->reference, $record->status, $record->needs_approval, $record->owner_user_id]);
        $this->assertSame(1, $this->told($this->lead));
        $this->act($record, 'approve', ['owner_user_id' => $this->asha->id])->assertForbidden();
        $this->submit(['kind' => 'obligation', 'category' => 'Insurance'])->assertForbidden();
        $this->submit(['kind' => 'it', 'category' => 'Outage'])->assertForbidden();

        $this->actingAs($this->ben)->get(route('admin.operations.records.show', $record))->assertForbidden();
        $this->get(route('admin.operations.records.index', ['status' => 'all']))->assertOk()->assertDontSee('Gulu visit');

        $this->actingAs($this->lead)->get(route('admin.operations.records.show', $record))->assertOk()->assertSee('Approve and assign');
        $this->act($record, 'return')->assertSessionHasErrors('note');
        $this->act($record, 'return', ['note' => 'Add the hotel'])->assertSessionHasNoErrors();
        $this->actingAs($this->asha)->put(route('admin.operations.records.update', $record), ['title' => 'Gulu visit and hotel', 'category' => 'Travel', 'priority' => 'high', 'due_date' => '2026-12-18', 'destination' => 'Gulu', 'travel_from' => '2026-12-20', 'travel_to' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->actingAs($this->lead);
        $this->act($record, 'approve', ['owner_user_id' => $this->ben->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->told($this->ben));

        $this->actingAs($this->ben);
        $this->act($record, 'complete', ['note' => 'Booked', 'actual_cost' => 280000, 'evidence' => [UploadedFile::fake()->createWithContent('ticket.pdf', "%PDF-1.4\n%%EOF"), UploadedFile::fake()->create('second.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->act($record, 'verify')->assertForbidden();
        $this->actingAs($this->asha)->get(route('admin.operations.records.show', $record))->assertOk()->assertSee('ticket.pdf');
        $event = $record->events()->whereNotNull('file_path')->sole();
        $this->get(route('admin.operations.records.file', $event))->assertOk();
        $more = route('admin.operations.records.file', [$event, 'more' => $event->furtherFiles()->sole()->id]);
        $this->get($more)->assertOk();
        $this->act($record, 'verify')->assertSessionHasNoErrors();
        $this->assertSame('closed', $record->fresh()->status);
        $this->act($record, 'cancel', ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->staff('Other'))->get(route('admin.operations.records.file', $event))->assertForbidden();
        $this->get($more)->assertForbidden();
    }

    public function test_nobody_approves_their_own_request_not_even_the_lead(): void
    {
        $this->actingAs($this->lead);
        $this->submit(['estimated_cost' => 50000, 'owner_user_id' => $this->asha->id])->assertSessionHasNoErrors();
        $record = OperationsRecord::sole();
        $this->assertSame('submitted', $record->status);
        $this->act($record, 'approve', ['owner_user_id' => $this->asha->id])->assertForbidden();
        $this->actingAs($this->director);
        $this->act($record, 'approve', ['owner_user_id' => $this->asha->id])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $record->fresh()->status);
    }

    public function test_an_obligation_needs_evidence_and_comes_back_when_it_repeats(): void
    {
        $this->actingAs($this->lead);
        $this->submit(['kind' => 'obligation', 'category' => 'Permit or licence', 'title' => 'NGO permit', 'recurrence' => 'yearly', 'owner_user_id' => $this->asha->id, 'due_date' => '2026-12-31'])->assertSessionHasNoErrors();
        $record = OperationsRecord::sole();
        $this->actingAs($this->asha);
        $this->act($record, 'complete', ['note' => 'Renewed'])->assertSessionHasErrors('evidence');
        $this->act($record, 'complete', ['note' => 'Renewed', 'evidence' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHasNoErrors();
        $this->actingAs($this->lead);
        $this->act($record, 'verify')->assertSessionHasNoErrors();
        $next = OperationsRecord::where('status', 'in_progress')->sole();
        $this->assertSame(['CMP-2026-0002', '2027-12-31', $this->asha->id], [$next->reference, $next->due_date->toDateString(), $next->owner_user_id]);
    }

    public function test_reminders_go_out_before_the_due_date_and_overdue_work_escalates_by_working_days(): void
    {
        $head = $this->staff('Hana Head');
        $department = Department::create(['name' => 'Logistics Test', 'code' => 'LGT', 'is_active' => true, 'head_user_id' => $head->id]);
        $record = $this->record(['due_date' => '2026-12-22', 'department_id' => $department->id]); // four working days away
        $this->artisan('operations:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->told($this->asha));

        $this->travelTo('2026-12-17 08:00:00');
        $this->artisan('operations:send-reminders');
        $this->artisan('operations:send-reminders');
        $this->assertSame([1, 0], [$this->told($this->asha), $this->told($head)]);

        $this->travelTo('2026-12-23 08:00:00');
        $this->artisan('operations:send-reminders');
        $this->artisan('operations:send-reminders');
        $this->assertSame([2, 1, 0], [$this->told($this->asha), $this->told($head), $this->told($this->lead)]);

        $this->travelTo('2026-12-24 08:00:00');
        $this->artisan('operations:send-reminders');
        $this->assertSame([1, 0], [$this->told($this->lead), $this->told($this->director)]);

        $this->travelTo('2026-12-29 08:00:00');
        $this->artisan('operations:send-reminders');
        $this->assertSame(1, $this->told($this->director));
        $this->assertSame(3, $record->fresh()->escalation_level);
        $this->assertTrue($record->events()->where('action', 'Escalated to the COO')->exists());
        $this->assertContains('Operations work due or overdue', array_column(app(StaffWorkspaceService::class)->myWork($this->asha), 'label'));

        $this->actingAs($this->asha);
        $this->act($record, 'reschedule', ['due_date' => '2027-01-15'])->assertSessionHasErrors('note');
        $this->act($record, 'reschedule', ['due_date' => '2027-01-15', 'note' => 'Supplier closed'])->assertSessionHasNoErrors();
        $this->assertSame(0, $record->fresh()->escalation_level);
    }

    public function test_kpis_never_turn_missing_data_into_zero_and_follow_the_branch(): void
    {
        $value = fn (string $key, ...$scope) => collect(app(OperationsKpiService::class)->metrics(now()->startOfMonth(), now()->endOfMonth(), ...$scope))->firstWhere('key', $key)['value'];
        foreach (['requests_on_time', 'obligations_on_time', 'it_availability', 'backups_passed', 'critical_risks', 'deliveries_on_time', 'workplan_completed', 'budget_used'] as $key) {
            $this->assertNull($value($key), $key);
        }
        $branch = Branch::create(['name' => 'Gulu Test', 'code' => 'GLT', 'is_active' => true]);
        $this->record(['due_date' => '2026-12-10', 'completed_at' => '2026-12-10 15:00:00', 'status' => 'completed', 'branch_id' => $branch->id]);
        $this->record(['due_date' => '2026-12-11', 'completed_at' => '2026-12-14 09:00:00', 'status' => 'closed']);
        $this->record(['due_date' => '2026-12-12', 'status' => 'cancelled']);
        $this->record(['due_date' => '2026-12-28']); // not due yet
        $this->assertSame(50.0, $value('requests_on_time'));
        $this->assertSame(100.0, $value('requests_on_time', $branch->id));

        $this->actingAs($this->staff('Ivy IT', 'it-lead'));
        $it = fn ($over) => $this->submit($over + ['kind' => 'it', 'title' => 'Nightly', 'due_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $it(['category' => 'Backup check', 'check_result' => 'passed']);
        $it(['category' => 'Backup check', 'check_result' => 'failed']);
        $it(['category' => 'Outage', 'downtime_minutes' => 223]);
        $this->assertSame(50.0, $value('backups_passed'));
        $this->assertSame(99.0, $value('it_availability')); // 223 of the 22,200 minutes so far
        $this->assertSame(1, OperationsRecord::where('kind', 'it')->where('status', 'closed')->count());

        $this->actingAs($this->lead)->get(route('admin.operations.management', ['branch' => $branch->id]))->assertOk()->assertSee('Gulu Test')->assertSee('whole organisation');
        $this->get(route('admin.operations.management', ['export' => 'pdf', 'period' => 'quarter']))->assertOk();
        $this->get(route('admin.operations.records.index', ['export' => 'csv', 'status' => 'all']))->assertOk();
        $this->actingAs($this->asha)->get(route('admin.operations.management'))->assertForbidden();
    }

    public function test_the_board_reads_only_snapshots_approved_by_someone_else(): void
    {
        $board = $this->staff('Bella Board', 'board-member');
        $this->assertSame(['admin.dashboard', 'admin.operations.index'], array_column(DashboardAreas::for($board), 'route'));
        $this->actingAs($this->lead)->post(route('admin.operations.snapshots.prepare'), ['year' => 2026, 'quarter' => 3, 'highlights' => 'Lease ends soon', 'decisions' => 'Renew the lease'])->assertSessionHasNoErrors();
        $snapshot = OperationsSnapshot::sole();
        $this->get(route('admin.operations.board'))->assertOk()->assertSee('Lease ends soon');
        $this->post(route('admin.operations.snapshots.approve', $snapshot))->assertForbidden();

        $this->actingAs($board)->get(route('admin.operations.index'))->assertRedirect(route('admin.operations.board'));
        $this->get(route('admin.operations.board'))->assertOk()->assertDontSee('Lease ends soon');
        $this->get(route('admin.operations.board', ['snapshot' => $snapshot->id]))->assertNotFound();

        $this->actingAs($this->director)->post(route('admin.operations.snapshots.approve', $snapshot))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->told($board, 'operations_snapshot'));
        $this->actingAs($this->lead)->post(route('admin.operations.snapshots.prepare'), ['year' => 2026, 'quarter' => 3])->assertStatus(422);

        $this->actingAs($board)->get(route('admin.operations.board'))->assertOk()->assertSee('Lease ends soon')->assertDontSee('Prepare a quarter');
        $this->get(route('admin.operations.board', ['snapshot' => $snapshot->id, 'export' => 'pdf']))->assertOk();
        foreach (['admin.operations.management', 'admin.operations.calendar', 'admin.operations.records.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->submit()->assertForbidden();

        // A quarter that is still running cannot be approved.
        $this->actingAs($this->lead)->post(route('admin.operations.snapshots.prepare'), ['year' => 2026, 'quarter' => 4])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('admin.operations.snapshots.approve', OperationsSnapshot::where('quarter', 4)->sole()))->assertSessionHasErrors('snapshot');
        $this->actingAs($this->asha)->get(route('admin.operations.board'))->assertForbidden();
    }

    private function meeting(array $over = []): array
    {
        return $over + ['title' => 'Monthly meeting', 'type' => 'All staff', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'venue' => 'Boardroom', 'agenda' => 'Budget',
            'chair_user_id' => $this->lead->id, 'secretary_user_id' => $this->asha->id, 'attendee_ids' => [$this->ben->id]];
    }

    public function test_meetings_are_scheduled_changed_and_cancelled(): void
    {
        $this->actingAs($this->lead)->post(route('admin.meetings.store'), $this->meeting())->assertSessionHasNoErrors();
        $meeting = StaffMeeting::sole();
        $this->assertEqualsCanonicalizing([$this->lead->id, $this->asha->id, $this->ben->id], $meeting->attendees->modelKeys());
        $this->assertSame([0, 1, 1], [$this->told($this->lead, 'staff_meeting'), $this->told($this->asha, 'staff_meeting'), $this->told($this->ben, 'staff_meeting')]);
        foreach ([route('admin.administration.dashboard'), route('admin.meetings.index', ['status' => 'upcoming']), route('admin.operations.calendar')] as $url) {
            $this->get($url)->assertOk()->assertSee('Monthly meeting');
        }
        $this->get(route('admin.meetings.index', ['export' => 'csv']))->assertOk();
        $this->getJson(route('admin.meetings.people', ['q' => 'Ben St']))->assertOk()->assertJsonCount(1, 'people');
        $this->put(route('admin.meetings.minutes', $meeting), ['minutes' => 'Too soon'])->assertStatus(422);
        $this->put(route('admin.meetings.update', $meeting), $this->meeting(['venue' => 'Hall']))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->told($this->ben, 'staff_meeting'));
        $this->post(route('admin.meetings.store'), $this->meeting(['title' => '', 'venue' => '']))->assertSessionHasErrors(['title', 'venue']);
        $this->post(route('admin.meetings.cancel', $meeting))->assertSessionHasNoErrors();
        $this->assertSame(3, $this->told($this->ben, 'staff_meeting'));
        $this->delete(route('admin.meetings.destroy', $meeting))->assertForbidden();
    }

    public function test_the_minute_taker_drafts_shares_and_adds_actions(): void
    {
        $this->actingAs($this->lead)->post(route('admin.meetings.store'), $this->meeting(['starts_at' => now()->subHour()->format('Y-m-d\TH:i')]))->assertSessionHasNoErrors();
        $meeting = StaffMeeting::sole();
        $this->assertSame(0, $this->told($this->ben, 'staff_meeting'));
        $labels = fn () => array_column(app(StaffWorkspaceService::class)->myWork($this->asha), 'label');
        $this->assertContains('Meeting minutes to write', $labels());

        $this->actingAs($this->asha)->get(route('admin.meetings.show', $meeting))->assertOk()->assertSee('Save and share')->assertDontSee('id="meetingForm"', false);
        $this->put(route('admin.meetings.minutes', $meeting), ['share' => 1])->assertSessionHasErrors('minutes');
        $this->put(route('admin.meetings.minutes', $meeting), ['minutes' => 'Budget was agreed', 'attendance' => [$this->ben->id => 'present'], 'minutes_file' => [UploadedFile::fake()->createWithContent('signed.pdf', "%PDF-1.4\n%%EOF"), UploadedFile::fake()->create('second.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
        $action = ['kind' => 'action', 'category' => 'Meeting action', 'title' => 'Send the budget', 'staff_meeting_id' => $meeting->id, 'owner_user_id' => $this->ben->id];
        $this->submit($action)->assertSessionHasNoErrors();
        $this->submit(['staff_meeting_id' => null] + $action)->assertForbidden();
        $this->assertSame(['in_progress', $meeting->id, 1], [OperationsRecord::sole()->status, OperationsRecord::sole()->staff_meeting_id, $this->told($this->ben)]);
        $this->put(route('admin.meetings.update', $meeting), [])->assertForbidden();

        // A draft stays hidden from the other people invited.
        $this->actingAs($this->ben)->get(route('admin.meetings.show', $meeting))->assertOk()->assertDontSee('Budget was agreed')->assertSee('have not been shared yet');
        $this->get(route('admin.meetings.pdf', $meeting))->assertForbidden();
        $this->get(route('admin.meetings.file', $meeting))->assertForbidden();
        $this->get(route('admin.meetings.index', ['search' => 'was agreed']))->assertOk()->assertDontSee('Monthly meeting');
        $this->put(route('admin.meetings.minutes', $meeting), ['minutes' => 'Hijack'])->assertForbidden();
        $this->get(route('admin.operations.index'))->assertOk()->assertSee('Send the budget');

        $this->actingAs($this->asha)->put(route('admin.meetings.minutes', $meeting), ['minutes' => 'Budget was agreed', 'share' => 1])->assertSessionHasNoErrors();
        $this->assertSame('present', $meeting->attendees()->find($this->ben->id)->pivot->attendance);
        $this->assertSame(1, $this->told($this->ben, 'staff_meeting'));
        $this->assertNotContains('Meeting minutes to write', $labels());
        $this->actingAs($this->ben)->get(route('admin.meetings.show', $meeting))->assertOk()->assertSee('Budget was agreed')->assertSee('Send the budget');
        $this->get(route('admin.meetings.pdf', $meeting))->assertOk();
        $this->get(route('admin.meetings.file', $meeting))->assertOk();
        $this->get(route('admin.meetings.file', [$meeting, 'more' => $meeting->furtherFiles()->sole()->id]))->assertOk();
        $this->get(route('admin.meetings.show', $meeting))->assertSee('second.pdf');

        $this->actingAs($this->staff('Olga Other'))->get(route('admin.meetings.show', $meeting))->assertForbidden();
        $this->get(route('admin.meetings.file', $meeting))->assertForbidden();
    }
}
