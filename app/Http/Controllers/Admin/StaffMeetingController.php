<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\RoomBooking;
use App\Models\StaffMeeting;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\OperationsAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffMeetingController extends Controller
{
    use ExportsTables;

    private const DISK = 'local';

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $visible = fn () => StaffMeeting::visibleTo($user);
        $status = (string) $request->query('status');

        $query = $visible()->with(['chair:id,name', 'secretary:id,name'])->withCount('attendees')
            ->when($status === 'upcoming', fn ($q) => $q->upcoming())
            ->when($status === 'due', fn ($q) => $q->minutesDue())
            ->when($status === 'shared', fn ($q) => $q->whereNull('cancelled_at')->whereNotNull('minutes_shared_at'))
            ->when($status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
            ->when(in_array($request->query('type'), StaffMeeting::TYPES, true), fn ($q) => $q->where('type', $request->query('type')))
            // Draft minutes are never searched, so a search cannot hint at what they say.
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")
                ->orWhere('agenda', 'like', "%{$s}%")->orWhere('venue', 'like', "%{$s}%")
                ->orWhere(fn ($m) => $m->whereNotNull('minutes_shared_at')->where('minutes', 'like', "%{$s}%"))))
            ->orderBy('starts_at', $status === 'upcoming' ? 'asc' : 'desc')->orderByDesc('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Staff Meetings', $query, [
                'Meeting' => 'title', 'Type' => 'type', 'Date' => fn ($m) => $m->starts_at->format('d M Y H:i'), 'Venue' => 'venue',
                'Chair' => fn ($m) => $m->chair?->name, 'Minute taker' => fn ($m) => $m->secretary?->name,
                'Invited' => fn ($m) => $m->attendees_count, 'Status' => fn ($m) => $m->state()[0],
            ]);
        }

        return view('admin.meetings.index', [
            'meetings' => $query->paginate(20)->withQueryString(),
            'canManage' => OperationsAccess::manages($user),
            'stats' => [
                'upcoming' => $visible()->upcoming()->count(),
                'due' => $visible()->minutesDue()->count(),
                'shared' => $visible()->whereNull('cancelled_at')->whereNotNull('minutes_shared_at')->count(),
            ],
        ]);
    }

    /** Staff for the people picker. */
    public function people(Request $request)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'group' => ['nullable', 'string', 'max:40']]);
        $term = trim((string) ($data['q'] ?? ''));

        return response()->json(['people' => OperationsAccess::staff()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->when(empty($data['group']), fn ($q) => $q->limit(30))
            ->get(['id', 'name', 'email'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'meta' => $u->email])]);
    }

    public function show(Request $request, StaffMeeting $meeting)
    {
        $user = $request->user();
        $this->authorizeView($user, $meeting);

        return view('admin.meetings.show', [
            'meeting' => $meeting->load(['chair:id,name', 'secretary:id,name', 'actions.owner:id,name', 'attendees' => fn ($q) => $q->orderBy('name')]),
            'canManage' => OperationsAccess::manages($user),
            'canRecord' => $meeting->canRecord($user),
            'canRead' => $meeting->canReadMinutes($user),
            'canDelete' => $user->isSuperAdmin(),
        ] + OperationsRecordController::formData($user));
    }

    public function store(Request $request)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        [$data, $people, $room] = $this->validated($request, null);
        $meeting = DB::transaction(function () use ($data, $people, $room, $request) {
            $meeting = StaffMeeting::create($data + ['created_by' => $request->user()->id]);
            $meeting->attendees()->sync($people);
            $this->bookRoom($meeting, $room, $people, $request->user());

            return $meeting;
        });
        // A past meeting is only being recorded: nobody needs an invitation to it.
        if (! $meeting->hasStarted()) {
            $this->tell($meeting, $people, $request->user(), 'Meeting: '.$meeting->title, 'You are invited. '.$this->when($meeting));
        }

        return redirect()->route('admin.meetings.show', $meeting)->with('success', $meeting->hasStarted() ? 'Meeting recorded. You can add its minutes now.' : 'Meeting scheduled and staff invited.');
    }

    public function update(Request $request, StaffMeeting $meeting)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        abort_if($meeting->cancelled_at, 422, 'This meeting was cancelled.');
        [$data, $people, $room] = $this->validated($request, $meeting);
        $meeting->fill($data);
        $moved = $meeting->isDirty(['starts_at', 'ends_at', 'venue', 'meeting_link']);
        $changes = DB::transaction(function () use ($meeting, $people, $room, $request) {
            $meeting->save();
            $this->bookRoom($meeting, $room, $people, $request->user());

            return $meeting->attendees()->sync($people); // keeps the attendance of whoever stays
        });
        if (! $meeting->hasStarted()) {
            $new = array_map('intval', $changes['attached']);
            $this->tell($meeting, $new, $request->user(), 'Meeting: '.$meeting->title, 'You are invited. '.$this->when($meeting));
            if ($moved) {
                $this->tell($meeting, array_diff($people, $new), $request->user(), 'Meeting changed: '.$meeting->title, 'The time or place has changed. '.$this->when($meeting));
            }
        }

        return back()->with('success', 'Meeting updated.');
    }

    public function cancel(Request $request, StaffMeeting $meeting)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        abort_if($meeting->cancelled_at || $meeting->hasMinutes(), 422, 'A meeting that has minutes cannot be cancelled.');
        $meeting->update(['cancelled_at' => now()]);
        if (RoomBooking::ready()) {
            $meeting->booking?->update(['cancelled_at' => now(), 'cancelled_by' => $request->user()->id, 'cancel_reason' => 'Meeting cancelled']);
        }
        if (! $meeting->hasStarted()) {
            $this->tell($meeting, $meeting->attendees()->pluck('users.id')->all(), $request->user(), 'Meeting cancelled: '.$meeting->title, 'It was planned for '.$meeting->starts_at->format('D d M Y, H:i').'.');
        }

        return back()->with('success', 'Meeting cancelled.');
    }

    public function destroy(Request $request, StaffMeeting $meeting)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $meeting->delete();
        if ($meeting->minutes_path) {
            Storage::disk(self::DISK)->delete($meeting->minutes_path);
        }

        return redirect()->route('admin.meetings.index')->with('success', 'Meeting deleted.');
    }

    /** Attendance and minutes, kept as a draft or shared with everyone invited. */
    public function saveMinutes(Request $request, StaffMeeting $meeting)
    {
        abort_unless($meeting->canRecord($request->user()), 403);
        abort_if($meeting->cancelled_at || ! $meeting->hasStarted(), 422, 'Minutes can be added once the meeting has started.');
        $data = $request->validate([
            'minutes' => ['nullable', 'string', 'max:100000'],
            'minutes_file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'attendance' => ['nullable', 'array'],
            'attendance.*' => ['nullable', Rule::in(array_keys(StaffMeeting::ATTENDANCE))],
            'share' => ['nullable', 'boolean'],
        ]);
        $file = $request->file('minutes_file');
        $sharing = $request->boolean('share') && ! $meeting->minutes_shared_at;
        if (blank($data['minutes'] ?? null) && ! $file && ! $meeting->minutes_path && ($sharing || $meeting->minutes_shared_at)) {
            throw ValidationException::withMessages(['minutes' => 'Write the minutes or attach them before sharing.']);
        }

        $old = $meeting->minutes_path;
        $meeting->minutes = $data['minutes'] ?? null;
        if ($file) {
            $meeting->fill(['minutes_path' => $file->store('staff-meetings', self::DISK), 'minutes_name' => Str::limit($file->getClientOriginalName(), 200, '')]);
        }
        if ($sharing) {
            $meeting->minutes_shared_at = now();
        }
        DB::transaction(function () use ($meeting, $data) {
            $meeting->save();
            foreach ($meeting->attendees()->pluck('users.id') as $id) {
                if (array_key_exists($id, $data['attendance'] ?? [])) {
                    $meeting->attendees()->updateExistingPivot($id, ['attendance' => $data['attendance'][$id]]);
                }
            }
        });
        if ($file && $old) {
            Storage::disk(self::DISK)->delete($old);
        }
        if ($sharing) {
            $this->tell($meeting, $meeting->attendees()->pluck('users.id')->all(), $request->user(), 'Minutes: '.$meeting->title, 'The minutes of the meeting on '.$meeting->starts_at->format('d M Y').' are ready to read.');
        }

        return back()->with('success', $sharing ? 'Minutes shared with everyone invited.' : 'Minutes saved.');
    }

    public function file(Request $request, StaffMeeting $meeting)
    {
        $this->authorizeView($request->user(), $meeting);
        abort_unless($meeting->canReadMinutes($request->user()), 403);
        abort_unless($meeting->minutes_path && Storage::disk(self::DISK)->exists($meeting->minutes_path), 404);

        return Storage::disk(self::DISK)->download($meeting->minutes_path, Str::ascii($meeting->minutes_name ?: 'minutes'), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function pdf(Request $request, StaffMeeting $meeting)
    {
        $this->authorizeView($request->user(), $meeting);
        abort_unless($meeting->canReadMinutes($request->user()) && filled($meeting->minutes), 403);

        return Pdf::loadView('admin.meetings.pdf', ['meeting' => $meeting->load(['chair', 'secretary', 'actions.owner', 'attendees' => fn ($q) => $q->orderBy('name')])])
            ->setPaper('a4')->download('minutes-'.Str::slug($meeting->title).'-'.$meeting->starts_at->format('Y-m-d').'.pdf');
    }

    private function authorizeView(User $user, StaffMeeting $meeting): void
    {
        abort_unless(StaffMeeting::visibleTo($user)->whereKey($meeting->id)->exists(), 403);
    }

    /** @return array{0: array, 1: list<int>, 2: ?int} meeting fields, everyone invited (chair and minute taker included), and the room to book */
    private function validated(Request $request, ?StaffMeeting $meeting): array
    {
        // People already on the meeting stay valid after leaving, so old meetings can still be edited.
        $allowed = [...OperationsAccess::staff()->pluck('id')->all(), ...($meeting ? [...$meeting->attendees()->pluck('users.id')->all(), ...array_filter([$meeting->chair_user_id, $meeting->secretary_user_id])] : [])];
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(StaffMeeting::TYPES)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'required_with:room_id', 'date', 'after:starts_at'],
            'room_id' => ['nullable', 'integer', Rule::exists('administration_entries', 'id')->where('register', 'meeting_rooms')],
            'venue' => ['nullable', 'required_without_all:meeting_link,room_id', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url:http,https', 'max:500'],
            'agenda' => ['nullable', 'string', 'max:10000'],
            'chair_user_id' => ['required', 'integer', Rule::in($allowed)],
            'secretary_user_id' => ['required', 'integer', Rule::in($allowed)],
            'attendee_ids' => ['required', 'array', 'max:1000'],
            'attendee_ids.*' => ['integer', Rule::in($allowed)],
        ], ['ends_at.required_with' => 'Add an end time, so the room can be booked.', 'venue.required_without_all' => 'Add a venue or an online link.', 'attendee_ids.required' => 'Invite at least one person.'],
            ['starts_at' => 'start', 'ends_at' => 'end', 'chair_user_id' => 'chair', 'secretary_user_id' => 'minute taker', 'attendee_ids.*' => 'staff member']);
        $people = array_values(array_unique(array_map('intval', [...$data['attendee_ids'], $data['chair_user_id'], $data['secretary_user_id']])));
        $room = empty($data['room_id']) ? null : (int) $data['room_id'];
        if ($room) {
            $data['venue'] = Str::limit(RoomBooking::roomName(RoomBooking::rooms()->findOrFail($room)), 250, '');
        }
        unset($data['attendee_ids'], $data['room_id']);

        return [$data, $people, $room];
    }

    /** Keeps the meeting's room booking in step with the meeting. A meeting already held is only recorded, not booked. */
    private function bookRoom(StaffMeeting $meeting, ?int $room, array $people, User $by): void
    {
        if (! RoomBooking::ready()) {
            return;
        }
        $booking = RoomBooking::where('staff_meeting_id', $meeting->id)->first();
        if ($meeting->hasStarted()) {
            // Moved to the past before it was held: the slot it had is free again.
            if ($booking?->starts_at->isFuture()) {
                $booking->delete();
            }

            return;
        }
        if (! $room) {
            $booking?->delete();

            return;
        }
        RoomBooking::reserve($room, [[$meeting->starts_at, $meeting->ends_at]], ['staff_meeting_id' => $meeting->id, 'title' => $meeting->title, 'booked_by' => $booking?->booked_by ?? $by->id,
            // With an online link some people join from elsewhere, so the room may be smaller.
            'people' => $meeting->meeting_link ? null : count($people)], $booking);
    }

    private function when(StaffMeeting $meeting): string
    {
        return $meeting->starts_at->format('D d M Y, H:i').($meeting->venue ? ' at '.$meeting->venue : ' online').'.';
    }

    private function tell(StaffMeeting $meeting, array $ids, User $by, string $title, string $message): void
    {
        $ids = array_diff(array_map('intval', $ids), [(int) $by->id]);
        if ($ids) {
            $this->notifications->notifyMany(User::whereIn('id', $ids)->where('status', 'active')->get(), 'staff_meeting', Str::limit($title, 180), $message, route('admin.meetings.show', $meeting, false));
        }
    }
}
