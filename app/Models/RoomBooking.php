<?php

namespace App\Models;

use App\Support\AdministrationAccess;
use App\Support\OperationsAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** A meeting room held for a time. Rooms are entries of the "meeting_rooms" administration register. */
class RoomBooking extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'people' => 'integer'];

    /** False until the migration has run, so the links stay hidden. */
    public static function ready(): bool { return Schema::hasTable('room_bookings'); }

    public function room(): BelongsTo { return $this->belongsTo(AdministrationEntry::class, 'room_id'); }
    public function booker(): BelongsTo { return $this->belongsTo(User::class, 'booked_by'); }
    public function meeting(): BelongsTo { return $this->belongsTo(StaffMeeting::class, 'staff_meeting_id'); }

    public function scopeActive(Builder $query): Builder { return $query->whereNull('cancelled_at'); }

    /** Touching times do not clash: one meeting may end at 10:00 and the next start then. */
    public function scopeDuring(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public static function rooms(): Builder { return AdministrationEntry::where('register', 'meeting_rooms')->with(['building:id,title', 'branch:id,name'])->orderBy('title'); }

    public static function bookable(): Builder { return self::rooms()->where('status', 'Available'); }

    public static function roomName(AdministrationEntry $room): string
    {
        return $room->title.($room->building ? ', '.$room->building->title : '');
    }

    public static function managedBy(User $user): bool { return AdministrationAccess::manages($user) || OperationsAccess::manages($user); }

    /** A booking made by the meeting form is changed on the meeting. */
    public function canChange(User $user): bool
    {
        return ! $this->cancelled_at && ! $this->staff_meeting_id && $this->ends_at->isFuture() && ((int) $this->booked_by === (int) $user->id || self::managedBy($user));
    }

    /** Every member of staff sees when a room is taken, but not the subject of a meeting they are not invited to. */
    public function titleFor(User $user, array $visibleMeetings): string
    {
        return $this->staff_meeting_id && ! in_array((int) $this->staff_meeting_id, $visibleMeetings, true) && (int) $this->booked_by !== (int) $user->id ? 'Staff meeting' : $this->title;
    }

    /**
     * Saves new or changed bookings of one room, all or none. The room is locked while its times are
     * checked, so two people cannot take the same slot.
     *
     * @param  list<array{0:CarbonInterface,1:CarbonInterface}>  $slots  more than one only for a new booking
     */
    public static function reserve(int $roomId, array $slots, array $data, ?self $booking = null): void
    {
        DB::transaction(function () use ($roomId, $slots, $data, $booking) {
            $room = AdministrationEntry::where('register', 'meeting_rooms')->lockForUpdate()->find($roomId);
            $same = $booking && (int) $booking->room_id === $roomId;
            if (! $room || ($room->status !== 'Available' && ! $same)) {
                throw ValidationException::withMessages(['room_id' => 'That room cannot be booked now.']);
            }
            $capacity = (int) ($room->data['capacity'] ?? 0);
            if ($capacity && (int) ($data['people'] ?? 0) > $capacity) {
                throw ValidationException::withMessages(['people' => "{$room->title} holds {$capacity} people. Choose a bigger room."]);
            }
            foreach ($slots as [$from, $to]) {
                $clash = self::active()->during($from, $to)->where('room_id', $roomId)->when($booking, fn ($q) => $q->whereKeyNot($booking->id))->with('booker:id,name')->orderBy('starts_at')->first();
                if ($clash) {
                    $taken = self::active()->during($from, $to)->pluck('room_id');
                    $free = self::bookable()->whereNotIn('id', $taken)->pluck('title')->take(4)->join(', ');
                    throw ValidationException::withMessages(['room_id' => "{$room->title} is booked on {$clash->starts_at->format('D d M')} from {$clash->starts_at->format('H:i')} to ".$clash->ends_at->format($clash->ends_at->isSameDay($clash->starts_at) ? 'H:i' : 'D d M, H:i')
                        .($clash->booker ? " by {$clash->booker->name}" : '').'. '.($free ? "Free at that time: {$free}." : 'No other room is free at that time.')]);
                }
                $values = ['room_id' => $roomId, 'starts_at' => $from, 'ends_at' => $to] + $data;
                $booking ? $booking->update($values) : self::create($values);
            }
        });
    }
}
