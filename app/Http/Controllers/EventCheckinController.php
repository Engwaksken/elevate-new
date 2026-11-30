<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventRegistration;
use App\Services\EventRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EventCheckinController extends Controller
{
    /*
    | Shared links (each with a QR code on the event page):
    | - registration: /events/{event}/join/{registration_token}
    | - check-in:     /events/{event}/check-in/{checkin_token}
    | Both work for signed-in users and for guests without an account. The token
    | is what grants access, so the links also work for unpublished (invite-only) events.
    */

    public function join(Request $request, Event $event, string $token, EventRegistrationService $registrations)
    {
        $this->assertToken($event->registration_token, $token);
        $this->rememberForLogin($request);

        return view('events.join', [
            'event' => $event,
            'token' => $token,
            'registration' => $request->user() ? $registrations->forUser($event, $request->user()) : null,
            'full' => $registrations->isFull($event),
        ]);
    }

    public function joinStore(Request $request, Event $event, string $token, EventRegistrationService $registrations)
    {
        $this->assertToken($event->registration_token, $token);

        if ($request->user()) {
            if (! $registrations->forUser($event, $request->user()) && $registrations->isFull($event)) {
                return back()->with('error', 'This event has reached capacity.');
            }
            $registrations->registerUser($event, $request->user(), 'link');

            return redirect()->route('events.join', [$event, $token])->with('success', 'You are registered for '.$event->title.'.');
        }

        $data = $this->guestDetails($request, true);

        if ($registrations->emailHasAccount($data['email'] ?? null)) {
            return back()->withInput()->withErrors(['email' => 'An account already uses this email. Please sign in to register.']);
        }

        $existing = $registrations->findGuest($event, $data['email'] ?? null, $data['phone'] ?? null);
        if (! $existing && $registrations->isFull($event)) {
            return back()->withInput()->with('error', 'This event has reached capacity.');
        }

        $registration = $registrations->registerGuest($event, $data, 'link');

        return redirect()->route('events.join', [$event, $token])
            ->with('success', ($existing ? 'You were already registered' : 'You are registered').', '.$registration->displayName().'. At the event, scan the check-in QR code to record your attendance.');
    }

    /** Scanning the check-in QR: a signed-in user is checked in at once; a guest confirms who they are. */
    public function checkin(Request $request, Event $event, string $token, EventRegistrationService $registrations)
    {
        $this->assertToken($event->checkin_token, $token);
        $this->rememberForLogin($request);

        $record = null;
        if ($request->user() && $event->checkinOpen()) {
            $registration = $registrations->forUser($event, $request->user())
                ?? $registrations->registerUser($event, $request->user(), 'walk_in');
            $record = $registrations->checkIn($event, $registration, 'qr');
        }

        return view('events.checkin', [
            'event' => $event,
            'token' => $token,
            'open' => $event->checkinOpen(),
            'record' => $record,
        ]);
    }

    /** Guest check-in: find their registration by email or phone, or register them as a walk-in. */
    public function checkinStore(Request $request, Event $event, string $token, EventRegistrationService $registrations)
    {
        $this->assertToken($event->checkin_token, $token);

        if ($request->user()) {
            return redirect()->route('events.checkin', [$event, $token]);
        }
        if (! $event->checkinOpen()) {
            return back()->with('error', 'Check-in for this event is closed.');
        }

        $data = $this->guestDetails($request, false);
        if (blank($data['email'] ?? null) && blank($data['phone'] ?? null)) {
            return back()->withInput()->withErrors(['email' => 'Enter the email address or phone number you registered with.']);
        }
        if ($registrations->emailHasAccount($data['email'] ?? null)) {
            return back()->withInput()->withErrors(['email' => 'An account uses this email. Please sign in to check in.']);
        }

        $registration = $registrations->findGuest($event, $data['email'] ?? null, $data['phone'] ?? null);

        if (! $registration) {
            // Not registered: a walk-in needs their name.
            if (blank($data['name'] ?? null)) {
                return back()->withInput()->with('walk_in', true)->withErrors(['name' => 'We could not find your registration. Enter your full name to check in as a walk-in.']);
            }
            $registration = $registrations->registerGuest($event, $data, 'walk_in');
        }

        $record = $registrations->checkIn($event, $registration, 'qr');

        return redirect()->route('events.checkin', [$event, $token])
            ->with('success', 'Welcome, '.$registration->displayName().'! Your attendance is recorded'.($record->attendance_status === 'late' ? ' (late)' : '').'.');
    }

    private function assertToken(?string $expected, string $given): void
    {
        abort_unless($expected && hash_equals($expected, $given), 404);
    }

    /** After signing in, come back to this link. */
    private function rememberForLogin(Request $request): void
    {
        if (! $request->user()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }
    }

    private function guestDetails(Request $request, bool $nameRequired): array
    {
        return $request->validate([
            'name' => [$nameRequired ? 'required' : 'nullable', 'string', 'max:190'],
            'email' => [$nameRequired ? 'required_without:phone' : 'nullable', 'nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s]{7,40}$/'],
            'organisation' => ['nullable', 'string', 'max:190'],
        ], ['email.required_without' => 'Enter your email address or phone number.', 'phone.regex' => 'Enter a valid phone number.']);
    }

    public function calendar(Event $event)
    {
        abort_unless($event->is_published,404);

        $escape=fn($value)=>str_replace(["\\",",",";","\n"],["\\\\","\\,","\\;","\\n"],(string)$value);
        $start=$event->starts_at->copy()->utc()->format('Ymd\THis\Z');
        $end=($event->ends_at ?: $event->starts_at->copy()->addHour())->copy()->utc()->format('Ymd\THis\Z');

        $ics="BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//ElevateHer360//Events//EN\r\n";
        $ics.="BEGIN:VEVENT\r\nUID:event-{$event->id}@elevateher360\r\n";
        $ics.="DTSTAMP:".now()->utc()->format('Ymd\THis\Z')."\r\n";
        $ics.="DTSTART:{$start}\r\nDTEND:{$end}\r\n";
        $ics.="SUMMARY:".$escape($event->title)."\r\n";
        $ics.="DESCRIPTION:".$escape($event->description)."\r\n";
        $ics.="LOCATION:".$escape($event->venue ?: $event->meeting_url)."\r\n";
        $ics.="END:VEVENT\r\nEND:VCALENDAR\r\n";

        return response($ics,200,[
            'Content-Type'=>'text/calendar; charset=utf-8',
            'Content-Disposition'=>'attachment; filename="event-'.$event->id.'.ics"',
        ]);
    }
}