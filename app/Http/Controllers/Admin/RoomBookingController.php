<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\RoomBooking;
use App\Models\StaffMeeting;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\AdministrationAccess;
use App\Support\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Meeting room booking, open to all staff. */
class RoomBookingController extends Controller
{
    use ExportsTables;

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $this->staff($request);
        $day = rescue(fn () => Carbon::createFromFormat('!Y-m-d', (string) $request->query('date')), today(), false);
        $mine = $request->query('who') === 'mine';
        $visible = StaffMeeting::visibleTo($user)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $query = RoomBooking::active()->where('ends_at', '>=', now())->with(['room.building:id,title', 'booker:id,name'])
            ->when($mine, fn ($q) => $q->where('booked_by', $user->id))
            ->when($request->filled('room'), fn ($q) => $q->where('room_id', $request->integer('room')))
            ->orderBy('starts_at')->orderBy('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Room Bookings', $query, ['Room' => fn ($b) => RoomBooking::roomName($b->room), 'Booked for' => fn ($b) => $b->titleFor($user, $visible), 'From' => fn ($b) => $b->starts_at->format('d M Y H:i'),
                'To' => fn ($b) => $b->ends_at->format('d M Y H:i'), 'People' => 'people', 'Booked by' => fn ($b) => $b->booker?->name]);
        }

        $edit = $request->filled('edit') ? RoomBooking::find($request->integer('edit')) : null;

        return view('admin.administration.rooms', [
            'day' => $day, 'me' => $user, 'visible' => $visible, 'mine' => $mine,
            'rooms' => RoomBooking::rooms()->get(),
            'today' => RoomBooking::active()->during($day, $day->copy()->addDay())->with('booker:id,name')->orderBy('starts_at')->get()->groupBy('room_id'),
            'bookings' => $query->paginate(25)->withQueryString(),
            'edit' => $edit?->canChange($user) ? $edit : null,
            'keepsRooms' => AdministrationAccess::manages($user),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->staff($request);
        [$data, $from, $to] = $this->validated($request);
        $weeks = (int) ($request->validate(['weeks' => ['nullable', 'integer', 'min:1', 'max:12']])['weeks'] ?? 1);
        if ($weeks > 1 && $from->diffInDays($to) >= 7) {
            throw ValidationException::withMessages(['weeks' => 'A booking this long cannot repeat every week.']);
        }
        $slots = [];
        for ($i = 0; $i < $weeks; $i++) {
            $slots[] = [$from->copy()->addWeeks($i), $to->copy()->addWeeks($i)];
        }
        foreach ($slots as [$slotFrom, $slotTo]) {
            \App\Models\StaffMeeting::assertFree((int) $user->id, $slotFrom, $slotTo, 'starts_at');
        }
        RoomBooking::reserve((int) $data['room_id'], $slots, ['booked_by' => $user->id] + collect($data)->only(['title', 'people', 'notes'])->all());

        return redirect()->route('admin.rooms.index', ['date' => $from->toDateString()])->with('success', $weeks > 1 ? "Room booked for {$weeks} weeks." : 'Room booked.');
    }

    public function update(Request $request, RoomBooking $booking)
    {
        $user = $this->staff($request);
        abort_unless($booking->canChange($user), 403);
        [$data, $from, $to] = $this->validated($request, $booking);
        \App\Models\StaffMeeting::assertFree((int) $booking->booked_by, $from, $to, 'starts_at', (int) $booking->booked_by === (int) $user->id);
        RoomBooking::reserve((int) $data['room_id'], [[$from, $to]], collect($data)->only(['title', 'people', 'notes'])->all() + ['people' => null, 'notes' => null], $booking);
        if ($booking->wasChanged(['room_id', 'starts_at', 'ends_at'])) {
            $this->tellBooker($booking, $user, 'Room booking changed', 'Now '.RoomBooking::roomName($booking->room()->first()).', '.$booking->starts_at->format('D d M Y, H:i').' to '.$booking->ends_at->format('H:i').'.');
        }

        return redirect()->route('admin.rooms.index', ['date' => $from->toDateString()])->with('success', 'Booking changed.');
    }

    public function cancel(Request $request, RoomBooking $booking)
    {
        $user = $this->staff($request);
        abort_unless($booking->canChange($user), 403);
        $own = (int) $booking->booked_by === (int) $user->id;
        $data = $request->validate(['cancel_reason' => [$own ? 'nullable' : 'required', 'string', 'max:500']], ['cancel_reason.required' => 'Say why. The person who booked the room is told.']);
        $booking->update($data + ['cancelled_at' => now(), 'cancelled_by' => $user->id]);
        $this->tellBooker($booking, $user, 'Room booking cancelled', $booking->starts_at->format('D d M Y, H:i').'. Reason: '.($data['cancel_reason'] ?? ''));

        return redirect()->route('admin.rooms.index', ['date' => $booking->starts_at->toDateString()])->with('success', 'Booking cancelled. The room is free again.');
    }

    private function staff(Request $request): User
    {
        abort_unless(RoomBooking::ready(), 404);
        abort_if(OperationsAccess::boardOnly($request->user()), 403);

        return $request->user();
    }

    /** @return array{0:array,1:Carbon,2:Carbon} */
    private function validated(Request $request, ?RoomBooking $booking = null): array
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'before:'.now()->addYear()->toDateTimeString()],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'people' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['starts_at.before' => 'A room can be booked up to a year ahead.'], ['room_id' => 'room', 'title' => 'what it is for', 'starts_at' => 'start', 'ends_at' => 'end']);
        [$from, $to] = [Carbon::parse($data['starts_at']), Carbon::parse($data['ends_at'])];
        // A few minutes' grace for somebody already at the door; a running booking keeps its start.
        if ($from->lt(now()->subMinutes(15)) && ! ($booking && $booking->starts_at->equalTo($from))) {
            throw ValidationException::withMessages(['starts_at' => 'That time has already passed.']);
        }
        if ($to->isPast()) {
            throw ValidationException::withMessages(['ends_at' => 'That time has already passed.']);
        }
        if ($from->diffInDays($to) > 14) {
            throw ValidationException::withMessages(['ends_at' => 'One booking can last two weeks at most.']);
        }

        return [$data, $from, $to];
    }

    private function tellBooker(RoomBooking $booking, User $by, string $title, string $message): void
    {
        if ($booking->booked_by && (int) $booking->booked_by !== (int) $by->id) {
            $this->notifications->notifyMany(User::whereKey($booking->booked_by)->where('status', 'active')->get(), 'room_booking', \Illuminate\Support\Str::limit("{$title}: {$booking->title}", 180),
                "By {$by->name}. {$message}", route('admin.rooms.index', ['date' => $booking->starts_at->toDateString()], false));
        }
    }
}
