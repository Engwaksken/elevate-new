<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCertificateService;
use App\Services\ParticipantCertificateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Event appreciation certificates: the event's template, assigned staff,
 * sending to attendees by email, and statistics (Certificates tab of the event page).
 */
class EventCertificateController extends Controller
{
    use ExportsTables;

    public function __construct(private readonly EventCertificateService $service)
    {
    }

    /** CSV / Excel / PDF export of who received and downloaded a certificate. */
    public function export(Request $request, Event $event)
    {
        $this->authoriseManage($request, $event);
        $format = $this->exportFormat($request) ?? 'csv';

        return $this->exportTable($format, 'Event Certificates: '.$event->title, $this->service->attendees($event), [
            'Participant' => fn ($row) => $row['user']->name,
            'Email' => fn ($row) => $row['user']->email,
            'Attendance' => fn ($row) => ucfirst((string) $row['attendance']->attendance_status),
            'Certificate code' => fn ($row) => $row['certificate']?->certificate_code,
            'Sent' => fn ($row) => $row['certificate']?->sent_at?->format('Y-m-d H:i'),
            'Email status' => fn ($row) => $row['certificate']?->email_status,
            'Downloads' => fn ($row) => (int) ($row['certificate']?->download_count ?? 0),
            'Last downloaded' => fn ($row) => $row['certificate']?->last_downloaded_at?->format('Y-m-d H:i'),
        ], null, [], fn ($e) => $e->filename('event-certificates-'.$event->id));
    }

    public function send(Request $request, Event $event)
    {
        $this->authoriseManage($request, $event);

        $data = $request->validate([
            'mode' => ['required', 'in:selected,unsent'],
            'user_ids' => ['required_if:mode,selected', 'array', 'max:'.EventCertificateService::MAX_PER_SEND],
            'user_ids.*' => ['integer', 'distinct'],
        ], ['user_ids.required_if' => 'Select at least one attendee.']);

        $userIds = $data['mode'] === 'unsent'
            ? $this->service->attendees($event)->filter(fn ($row) => ! $row['certificate']?->sent_at)->map(fn ($row) => $row['user']->id)
            : collect($data['user_ids'] ?? []);

        if ($userIds->isEmpty()) {
            return $this->back($event)->with('error', 'Everyone who attended has already been sent a certificate.');
        }

        @set_time_limit(0);
        $result = $this->service->send($event, $userIds, $request->user());

        $parts = [$result['sent'].' emailed'];
        if ($result['no_email']) {
            $parts[] = $result['no_email'].' without an email address (in-app only)';
        }
        if ($result['failed']) {
            $parts[] = $result['failed'].' email '.str('failure')->plural($result['failed']);
        }
        if ($result['skipped']) {
            $parts[] = $result['skipped'].' skipped (not an active attendee)';
        }
        $more = $userIds->count() > EventCertificateService::MAX_PER_SEND ? ' Send again for the remaining attendees.' : '';

        return $this->back($event)->with($result['failed'] ? 'error' : 'success', 'Certificates: '.implode(', ', $parts).'.'.$more);
    }

    public function storeTemplate(Request $request, Event $event)
    {
        $this->authoriseManage($request, $event);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:190'],
            'orientation' => ['required', 'in:landscape,portrait'],
            'background' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);

        $path = $request->file('background')->store('certificate-templates', 'public');

        try {
            DB::transaction(function () use ($event, $data, $path, $request) {
                // The newest template is the one used; older ones for this event stop being used.
                CertificateTemplate::where('context_type', 'event')->where('event_id', $event->id)->update(['is_active' => false]);
                CertificateTemplate::create([
                    'name' => ($data['name'] ?? null) ?: $event->title.' certificate',
                    'context_type' => 'event',
                    'event_id' => $event->id,
                    'background_path' => $path,
                    'orientation' => $data['orientation'],
                    'is_active' => true,
                    'created_by' => $request->user()->id,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return $this->back($event)->with('success', 'Certificate template uploaded. Preview it before sending.');
    }

    public function destroyTemplate(Request $request, Event $event, CertificateTemplate $template)
    {
        $this->authoriseManage($request, $event);
        abort_unless($template->context_type === 'event' && (int) $template->event_id === (int) $event->id, 404);

        if ($template->background_path) {
            Storage::disk('public')->delete($template->background_path);
        }
        $template->delete();

        // Fall back to the previous upload, if any.
        if (! CertificateTemplate::where('context_type', 'event')->where('event_id', $event->id)->where('is_active', true)->exists()) {
            CertificateTemplate::where('context_type', 'event')->where('event_id', $event->id)->latest('id')->first()?->update(['is_active' => true]);
        }

        return $this->back($event)->with('success', 'Certificate template removed.');
    }

    /** What a certificate looks like, with the viewer's name. Nothing is issued. */
    public function preview(Request $request, Event $event, ParticipantCertificateService $certificates)
    {
        $this->authoriseManage($request, $event);

        return response($certificates->previewEvent($request->user(), $event), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificate-preview.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Admins choose which staff manage this event's certificates. */
    public function updateStaff(Request $request, Event $event)
    {
        abort_unless($this->service->isAdmin($request->user()), 403);

        $data = $request->validate([
            'staff_ids' => ['nullable', 'array', 'max:50'],
            'staff_ids.*' => ['integer', 'distinct'],
        ]);

        $ids = User::whereIn('id', $data['staff_ids'] ?? [])->where('user_type', 'staff')->pluck('id');
        $event->staff()->sync($ids->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id]])->all());

        return $this->back($event)->with('success', 'Event certificate staff updated.');
    }

    private function authoriseManage(Request $request, Event $event): void
    {
        abort_unless(
            $this->service->canManage($request->user(), $event),
            403,
            'Only administrators and staff assigned to this event can manage its certificates.'
        );
    }

    private function back(Event $event)
    {
        return redirect()->to(route('admin.events.view', $event).'#certificates');
    }
}
