<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Self-service registration and check-in through an event's shared links / QR codes,
 * for signed-in users and for guests without an account.
 */
class EventRegistrationService
{
    /** Checking in this long after the start is recorded as "late". */
    public const LATE_AFTER_MINUTES = 30;

    public function isFull(Event $event): bool
    {
        return $event->capacity && $event->registrations()->count() >= $event->capacity;
    }

    public function forUser(Event $event, User $user): ?EventRegistration
    {
        return $event->registrations()->where('user_id', $user->id)->first();
    }

    /** A guest's registration, matched by email, or else by phone number. */
    public function findGuest(Event $event, ?string $email, ?string $phone): ?EventRegistration
    {
        $email = $this->normaliseEmail($email);
        $phone = $this->normalisePhone($phone);

        if ($email && $match = $event->registrations()->whereNull('user_id')->where('guest_email', $email)->first()) {
            return $match;
        }

        if ($phone) {
            return $event->registrations()->whereNull('user_id')->whereNotNull('guest_phone')->get()
                ->first(fn (EventRegistration $r) => $this->normalisePhone($r->guest_phone) === $phone);
        }

        return null;
    }

    /** An account already uses this email: that person should sign in instead of registering as a guest. */
    public function emailHasAccount(?string $email): bool
    {
        $email = $this->normaliseEmail($email);

        return $email !== null && User::whereRaw('LOWER(email) = ?', [$email])->exists();
    }

    public function registerUser(Event $event, User $user, string $source): EventRegistration
    {
        $registration = EventRegistration::firstOrCreate(
            ['event_id' => $event->id, 'user_id' => $user->id],
            ['status' => 'registered', 'registered_at' => now(), 'source' => $source]
        );
        $event->invitations()->where('user_id', $user->id)->update(['status' => 'registered']);

        return $registration;
    }

    /** @param array{name:string,email?:?string,phone?:?string,organisation?:?string} $guest */
    public function registerGuest(Event $event, array $guest, string $source): EventRegistration
    {
        return DB::transaction(function () use ($event, $guest, $source) {
            $existing = $this->findGuest($event, $guest['email'] ?? null, $guest['phone'] ?? null);
            $details = [
                'guest_name' => Str::limit(trim($guest['name']), 190, ''),
                'guest_email' => $this->normaliseEmail($guest['email'] ?? null),
                'guest_phone' => trim((string) ($guest['phone'] ?? '')) ?: null,
                'guest_organisation' => trim((string) ($guest['organisation'] ?? '')) ?: null,
            ];

            if ($existing) {
                $existing->update(array_filter($details));

                return $existing;
            }

            return EventRegistration::create($details + [
                'event_id' => $event->id,
                'user_id' => null,
                'status' => 'registered',
                'registered_at' => now(),
                'source' => $source,
            ]);
        });
    }

    /** Record attendance (present, or late after LATE_AFTER_MINUTES); a repeat scan keeps the first time. */
    public function checkIn(Event $event, EventRegistration $registration, string $method): EventAttendanceRecord
    {
        $record = EventAttendanceRecord::firstWhere(['event_id' => $event->id, 'event_registration_id' => $registration->id]);

        if ($record && in_array($record->attendance_status, ['present', 'late'], true)) {
            return $record;
        }

        $late = now()->greaterThan($event->starts_at->copy()->addMinutes(self::LATE_AFTER_MINUTES));

        return EventAttendanceRecord::updateOrCreate(
            ['event_id' => $event->id, 'event_registration_id' => $registration->id],
            [
                'user_id' => $registration->user_id,
                'attendance_status' => $late ? 'late' : 'present',
                'check_in_at' => now(),
                'recorded_by' => auth()->id(),
                'check_in_method' => $method,
            ]
        );
    }

    public function normaliseEmail(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email));

        return $email !== '' ? $email : null;
    }

    /** Digits only, last 9 digits, so "+256 772 123456" and "0772123456" match. */
    public function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -9) : null;
    }
}
