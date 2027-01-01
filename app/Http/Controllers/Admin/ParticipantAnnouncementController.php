<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ParticipantAnnouncement;
use App\Services\AuditService;
use App\Services\ParticipantAnnouncementService;
use App\Support\GreetingAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/** The email to people imported from the old learning site: HR, the Communications Lead and administrators. */
class ParticipantAnnouncementController extends Controller
{
    public function __construct(private ParticipantAnnouncementService $announcements, private AuditService $audit)
    {
    }

    public function index(Request $request): View
    {
        $announcement = $this->current($request);

        return view('admin.participant-announcement.index', [
            'announcement' => $announcement,
            'stats' => $this->announcements->stats($announcement),
            'failed' => DB::table('participant_announcement_sends as s')->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.participant_announcement_id', $announcement->id)->where('s.status', '!=', 'sent')
                // One being sent this moment is not a problem yet.
                ->where(fn ($q) => $q->where('s.status', 'failed')->orWhere('s.created_at', '<', now()->subMinutes(10)))
                ->orderByDesc('s.id')->select('u.name', 'u.email', 's.status', 's.error', 's.created_at')->paginate(25),
            'stalled' => $announcement->status === 'sending' && now()->hour >= 9 && now()->hour < 18
                && ($announcement->last_run_at ?? $announcement->updated_at)->lt(now()->subMinutes(30)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $announcement = $this->current($request);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'per_day' => ['required', 'integer', 'min:10', 'max:1000'],
        ], [], ['body' => 'message', 'per_day' => 'emails a day']);
        $data['body'] = trim(str_replace("\r\n", "\n", $data['body']));

        $old = $announcement->only(array_keys($data));
        $announcement->fill($data);
        if ($announcement->isDirty(['subject', 'body'])) {
            if ($announcement->status === 'sending') {
                return $this->back('Pause sending before changing the text.', 'error')->withInput();
            }
            $announcement->tested_at = null;
        }
        $announcement->fill(['updated_by' => $request->user()->id])->save();
        $this->audit->log('participant_announcement', 'updated', $announcement, $old, $data);

        return $this->back('Saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        $announcement = $this->current($request);
        try {
            $this->announcements->deliver($request->user(), $announcement, 'Test: ');
        } catch (Throwable $e) {
            report($e);

            return $this->back('The test could not be sent. Check the email settings on the server.', 'error');
        }
        $announcement->update(['tested_at' => now()]);

        return $this->back('Test sent to '.$request->user()->email.'. Check that it arrived and reads well before you start.');
    }

    public function start(Request $request): RedirectResponse
    {
        $announcement = $this->current($request);
        if (! $announcement->tested_at) {
            return $this->back('Send yourself a test of this text first.', 'error');
        }
        if (config('mail.default') === 'log') {
            return $this->back('Email is not set up on this server: messages are only written to a log file.', 'error');
        }
        if (! $this->announcements->waiting($announcement)->exists()) {
            return $this->back('There is nobody left to email.', 'error');
        }

        return $this->change($request, $announcement, 'sending', 'Sending has started. The first emails go out within a few minutes, between 08:00 and 18:00.');
    }

    public function pause(Request $request): RedirectResponse
    {
        $announcement = $this->current($request);

        return $announcement->status === 'sending'
            ? $this->change($request, $announcement, 'paused', 'Paused. Press Continue when you are ready; nobody is emailed twice.')
            : $this->back('Nothing is being sent.', 'error');
    }

    /** Puts the failed ones back in line. Unconfirmed ones may have arrived, so they are left out. */
    public function retry(Request $request): RedirectResponse
    {
        $announcement = $this->current($request);
        $count = DB::table('participant_announcement_sends')->where('participant_announcement_id', $announcement->id)->where('status', 'failed')->delete();
        if ($announcement->status === 'finished' && $count) {
            $announcement->update(['status' => 'paused', 'paused_reason' => null]);
        }
        $this->audit->log('participant_announcement', 'retried', $announcement, [], ['failed' => $count]);

        return $this->back($count.' put back in line.'.($announcement->status === 'sending' ? '' : ' Press Continue to send them.'));
    }

    private function change(Request $request, ParticipantAnnouncement $announcement, string $status, string $text): RedirectResponse
    {
        $old = $announcement->only('status');
        $announcement->update(['status' => $status, 'paused_reason' => null, 'updated_by' => $request->user()->id]);
        if ($status === 'sending') {
            $announcement->update(['last_run_at' => null]);
        }
        $this->audit->log('participant_announcement', $status, $announcement, $old, ['status' => $status]);

        return $this->back($text);
    }

    private function current(Request $request): ParticipantAnnouncement
    {
        abort_unless(GreetingAccess::manages($request->user()), 403, 'Only HR, the Communications Lead and administrators can email imported participants.');
        abort_unless($this->announcements::ready(), 503, 'This page is being set up. Please try again shortly.');

        return ParticipantAnnouncement::current();
    }

    private function back(string $text, string $kind = 'success'): RedirectResponse
    {
        return redirect()->route('admin.participant-announcement.index')->with($kind, $text);
    }
}
