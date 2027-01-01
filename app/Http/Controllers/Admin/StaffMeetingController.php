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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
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
            'later' => $meeting->isRepeating() ? $meeting->series()->whereNull('cancelled_at')->where('starts_at', '>', $meeting->starts_at)->orderBy('starts_at')->get(['id', 'starts_at']) : collect(),
        ] + OperationsRecordController::formData($user));
    }

    public function store(Request $request)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        [$data, $people, $room, $repeat] = $this->validated($request, null);
        $start = Carbon::parse($data['starts_at']);
        $end = empty($data['ends_at']) ? null : Carbon::parse($data['ends_at']);
        $slots = $repeat ? $this->dates($start, $end, $repeat['days'], $repeat['until']) : [[$start, $end]];
        $this->checkLocks($people, $slots);
        $this->checkLeave($request, $people, $slots);

        $meetings = DB::transaction(function () use ($data, $people, $room, $repeat, $slots, $request) {
            $series = $repeat ? (string) Str::uuid() : null;
            $made = [];
            foreach ($slots as [$from, $to]) {
                $meeting = StaffMeeting::create(['starts_at' => $from, 'ends_at' => $to, 'series_id' => $series,
                    'repeat_days' => $repeat ? implode(',', $repeat['days']) : null, 'repeat_until' => $repeat['until'] ?? null] + $data + ['created_by' => $request->user()->id]);
                $meeting->attendees()->sync($people);
                $this->bookRoom($meeting, $room, $people, $request->user());
                $made[] = $meeting;
            }

            return $made;
        });
        $meeting = $meetings[0];
        // A past meeting is only being recorded: nobody needs an invitation to it.
        if (! $meeting->hasStarted()) {
            $this->tell($meeting, $people, $request->user(), 'Meeting: '.$meeting->title, 'You are invited. '.$this->when($meeting, count($meetings)));
        }

        return redirect()->route('admin.meetings.show', $meeting)->with('success', match (true) {
            count($meetings) > 1 => count($meetings).' meetings scheduled and staff invited.',
            $meeting->hasStarted() => 'Meeting recorded. You can add its minutes now.',
            default => 'Meeting scheduled and staff invited.',
        });
    }

    /**
     * Changes this meeting, or this one and the later dates of its series that have not started.
     * The later dates keep their own day and take the new time.
     */
    public function update(Request $request, StaffMeeting $meeting)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        abort_if($meeting->cancelled_at, 422, 'This meeting was cancelled.');
        [$data, $people, $room] = $this->validated($request, $meeting);
        $targets = $this->targets($request, $meeting);
        $start = Carbon::parse($data['starts_at']);
        $length = empty($data['ends_at']) ? null : $start->diffInSeconds(Carbon::parse($data['ends_at']));
        foreach ($targets as $target) {
            if ($target->is($meeting)) {
                $target->fill($data);

                continue;
            }
            $from = $target->starts_at->copy()->setTime($start->hour, $start->minute);
            $target->fill(['starts_at' => $from, 'ends_at' => $length === null ? null : $from->copy()->addSeconds($length)] + Arr::except($data, ['starts_at', 'ends_at']));
        }
        $moved = $targets->contains(fn ($m) => $m->isDirty(['starts_at', 'ends_at', 'venue', 'meeting_link']));
        $this->checkLocks($people, $targets->map(fn ($m) => [$m->starts_at, $m->ends_at])->all(), $targets->pluck('id')->all());
        // People already invited were checked when they were added; a new time checks everyone again.
        $this->checkLeave($request, $moved ? $people : array_diff($people, $meeting->attendees()->pluck('users.id')->map(fn ($id) => (int) $id)->all()),
            $targets->map(fn ($m) => [$m->starts_at, $m->ends_at])->all());

        $added = DB::transaction(function () use ($targets, $people, $room, $request) {
            $added = [];
            foreach ($targets as $target) {
                $target->save();
                $this->bookRoom($target, $room, $people, $request->user());
                // Sync keeps the attendance of whoever stays.
                array_push($added, ...array_map('intval', $target->attendees()->sync($people)['attached']));
            }

            return array_values(array_unique($added));
        });
        if (! $meeting->hasStarted()) {
            $count = $targets->count();
            $this->tell($meeting, $added, $request->user(), 'Meeting: '.$meeting->title, 'You are invited. '.$this->when($meeting, $count));
            if ($moved) {
                $this->tell($meeting, array_diff($people, $added), $request->user(), 'Meeting changed: '.$meeting->title, 'The time or place has changed. '.$this->when($meeting, $count));
            }
        }

        return back()->with('success', $targets->count() > 1 ? $targets->count().' meetings updated.' : 'Meeting updated.');
    }

    public function cancel(Request $request, StaffMeeting $meeting)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        abort_if($meeting->cancelled_at || $meeting->hasMinutes(), 422, 'A meeting that has minutes cannot be cancelled.');
        // Later dates that already have minutes were held, so they stay.
        $targets = $this->targets($request, $meeting)->reject(fn ($m) => ! $m->is($meeting) && $m->hasMinutes());
        DB::transaction(function () use ($targets, $request) {
            foreach ($targets as $target) {
                $target->update(['cancelled_at' => now()]);
                if (RoomBooking::ready()) {
                    $target->booking?->update(['cancelled_at' => now(), 'cancelled_by' => $request->user()->id, 'cancel_reason' => 'Meeting cancelled']);
                }
            }
        });
        if (! $meeting->hasStarted()) {
            $this->tell($meeting, $meeting->attendees()->pluck('users.id')->all(), $request->user(), 'Meeting cancelled: '.$meeting->title,
                $targets->count() > 1 ? 'It will not meet from '.$meeting->starts_at->format('D d M Y').' onwards ('.$targets->count().' dates).' : 'It was planned for '.$meeting->starts_at->format('D d M Y, H:i').'.');
        }

        return back()->with('success', $targets->count() > 1 ? $targets->count().' meetings cancelled.' : 'Meeting cancelled.');
    }

    /** @return \Illuminate\Support\Collection<int, StaffMeeting> this meeting, then the later dates of its series when asked */
    private function targets(Request $request, StaffMeeting $meeting)
    {
        $later = $meeting->isRepeating() && $request->input('scope') === 'following'
            ? $meeting->series()->whereKeyNot($meeting->id)->whereNull('cancelled_at')->where('starts_at', '>', max($meeting->starts_at, now()))->orderBy('starts_at')->get()
            : collect();

        return collect([$meeting])->concat($later);
    }

    /**
     * Every date of a weekly meeting from the first start to the last day, on the days chosen.
     *
     * @return list<array{0:Carbon,1:?Carbon}>
     */
    private function dates(Carbon $start, ?Carbon $end, array $days, Carbon $until): array
    {
        $length = $end ? $start->diffInSeconds($end) : null;
        $slots = [];
        for ($day = $start->copy(); $day->toDateString() <= $until->toDateString(); $day->addDay()) {
            if (in_array($day->dayOfWeekIso, $days, true)) {
                $slots[] = [$day->copy(), $length === null ? null : $day->copy()->addSeconds($length)];
            }
            if (count($slots) > StaffMeeting::MAX_REPEATS) {
                throw ValidationException::withMessages(['repeat_until' => 'A series can hold at most '.StaffMeeting::MAX_REPEATS.' meetings. Choose an earlier last date or fewer days.']);
            }
        }
        if (! $slots) {
            throw ValidationException::withMessages(['repeat_days' => 'None of the chosen days falls between the start and the last date.']);
        }

        return $slots;
    }

    /**
     * Stops before inviting people who are on approved leave at the time, unless the organiser
     * ticks "invite them anyway" (the error key on_leave shows that box on the form).
     */
    private function checkLeave(Request $request, array $people, array $slots): void
    {
        $slots = array_values(array_filter($slots, fn ($s) => ($s[1] ?? $s[0]->copy()->addHour())->isFuture()));
        if (! $people || ! $slots || $request->boolean('invite_on_leave') || ! \Illuminate\Support\Facades\Schema::hasTable('leave_requests')) {
            return;
        }
        $days = collect($slots)->map(fn ($s) => $s[0]->copy()->startOfDay());
        $leave = DB::table('leave_requests')->join('employees', 'employees.id', '=', 'leave_requests.employee_id')->join('users', 'users.id', '=', 'employees.user_id')
            ->whereIn('employees.user_id', $people)->where('leave_requests.status', \App\Models\LeaveRequest::STATUS_HR_APPROVED)
            ->whereDate('leave_requests.start_date', '<=', $days->max())->whereDate('leave_requests.end_date', '>=', $days->min())
            ->get(['users.name', 'leave_requests.start_date', 'leave_requests.end_date']);
        $away = [];
        foreach ($leave as $row) {
            $from = Carbon::parse($row->start_date)->startOfDay();
            $to = Carbon::parse($row->end_date)->endOfDay();
            foreach ($days as $day) {
                if ($day->between($from, $to)) {
                    $away[$row->name][] = $day->format('D d M');
                }
            }
        }
        if (! $away) {
            return;
        }
        $list = collect($away)->map(fn ($dates, $name) => $name.' ('.collect($dates)->unique()->take(3)->join(', ').(count(array_unique($dates)) > 3 ? ' and more' : '').')')->values();
        throw ValidationException::withMessages(['on_leave' => $list->take(5)->join('; ').($list->count() > 5 ? ' and '.($list->count() - 5).' more' : '')
            .(count($away) === 1 ? ' is' : ' are').' on approved leave then. Leave them out, or tick "Invite them anyway".']);
    }

    /**
     * Refuses to put anyone into a meeting at a time another meeting has locked their calendar.
     * A meeting already held is only being recorded, so it is not checked.
     */
    private function checkLocks(array $people, array $slots, array $except = []): void
    {
        $slots = array_values(array_filter(array_map(fn ($s) => [$s[0], $s[1] ?? $s[0]->copy()->addHour()], $slots), fn ($s) => $s[0]->isFuture()));
        $clash = StaffMeeting::locking($people, $slots, $except)->first();
        if (! $clash) {
            return;
        }
        $names = $clash->attendees->pluck('name');
        $who = $names->take(3)->join(', ').($names->count() > 3 ? ' and '.($names->count() - 3).' more' : '');
        throw ValidationException::withMessages(['attendee_ids' => "{$who} ".($names->count() === 1 ? 'is' : 'are')." in \"{$clash->title}\" on {$clash->starts_at->format('D d M, H:i')} to {$clash->endsAt()->format('H:i')}, which locks their calendar. Choose another time or leave them out."]);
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
            'minutes_file' => ['nullable', \App\Support\ManyFiles::rule(['mimes:pdf,doc,docx', 'max:10240'])],
            'attendance' => ['nullable', 'array'],
            'attendance.*' => ['nullable', Rule::in(array_keys(StaffMeeting::ATTENDANCE))],
            'share' => ['nullable', 'boolean'],
        ]);
        $files = \App\Support\ManyFiles::from($request, 'minutes_file');
        $file = $files[0] ?? null;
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
        DB::transaction(function () use ($meeting, $data, $files) {
            $meeting->save();
            if ($files) {
                $meeting->keepMoreFiles(array_slice($files, 1), 'staff-meetings');
            }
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
        if ($more = $meeting->furtherFile($request->query('more'))) {
            return $more->send();
        }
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

    /** @return array{0: array, 1: list<int>, 2: ?int, 3: ?array{days: list<int>, until: Carbon}} meeting fields, everyone invited (chair and minute taker included), the room to book, and how a new meeting repeats */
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
            'locks_calendar' => ['nullable', 'boolean'],
            // Repeats are chosen when the meeting is made; after that each date is changed on its own or with the later ones.
            'repeats' => ['nullable', 'boolean', Rule::prohibitedIf($meeting !== null)],
            'repeat_days' => ['nullable', 'required_if_accepted:repeats', 'array', 'max:7'],
            'repeat_days.*' => ['integer', Rule::in(array_keys(StaffMeeting::DAYS))],
            'repeat_until' => ['nullable', 'required_if_accepted:repeats', 'date'],
            'scope' => ['nullable', Rule::in(['one', 'following'])],
        ], ['ends_at.required_with' => 'Add an end time, so the room can be booked.', 'venue.required_without_all' => 'Add a venue or an online link.', 'attendee_ids.required' => 'Invite at least one person.',
            'repeat_days.required_if_accepted' => 'Choose the days the meeting repeats on.', 'repeat_until.required_if_accepted' => 'Choose the last date the meeting repeats.'],
            ['starts_at' => 'start', 'ends_at' => 'end', 'chair_user_id' => 'chair', 'secretary_user_id' => 'minute taker', 'attendee_ids.*' => 'staff member', 'repeat_until' => 'last date']);
        $repeat = null;
        if (! $meeting && $request->boolean('repeats')) {
            $start = Carbon::parse($data['starts_at']);
            $until = Carbon::parse($data['repeat_until'])->startOfDay();
            if (! $start->isFuture()) {
                throw ValidationException::withMessages(['starts_at' => 'A repeating meeting starts in the future. Record a past meeting on its own.']);
            }
            if ($until->lt($start->copy()->startOfDay()) || $until->gt($start->copy()->addDays(StaffMeeting::MAX_REPEAT_DAYS))) {
                throw ValidationException::withMessages(['repeat_until' => 'The last date must be on or after the first meeting, and within a year of it.']);
            }
            $days = array_values(array_unique(array_map('intval', $data['repeat_days'])));
            sort($days);
            $repeat = ['days' => $days, 'until' => $until];
        }
        $data['locks_calendar'] = $request->boolean('locks_calendar');
        $people = array_values(array_unique(array_map('intval', [...$data['attendee_ids'], $data['chair_user_id'], $data['secretary_user_id']])));
        $room = empty($data['room_id']) ? null : (int) $data['room_id'];
        if ($room) {
            $data['venue'] = Str::limit(RoomBooking::roomName(RoomBooking::rooms()->findOrFail($room)), 250, '');
        }
        unset($data['attendee_ids'], $data['room_id'], $data['repeats'], $data['repeat_days'], $data['repeat_until'], $data['scope']);

        return [$data, $people, $room, $repeat];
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

    /** When and where; for several dates of a series, the pattern and the first date. */
    private function when(StaffMeeting $meeting, int $dates = 1): string
    {
        $place = ($meeting->venue ? ' at '.$meeting->venue : ' online');
        $lock = $meeting->locks_calendar ? ' Your calendar is held for it.' : '';

        return $dates > 1 && $meeting->isRepeating()
            ? $meeting->repeatLabel().', '.$meeting->starts_at->format('H:i').$place.". {$dates} meetings, the first on ".$meeting->starts_at->format('D d M Y').'.'.$lock
            : $meeting->starts_at->format('D d M Y, H:i').$place.'.'.$lock;
    }

    private function tell(StaffMeeting $meeting, array $ids, User $by, string $title, string $message): void
    {
        $ids = array_diff(array_map('intval', $ids), [(int) $by->id]);
        if ($ids) {
            $this->notifications->notifyMany(User::whereIn('id', $ids)->where('status', 'active')->get(), 'staff_meeting', Str::limit($title, 180), $message, route('admin.meetings.show', $meeting, false));
        }
    }
}
