<?php

namespace App\Services;

use App\Mail\SystemMail;
use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventCertificate;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Appreciation certificates for event attendees: who may manage them, issuing,
 * emailing them as PDF attachments, and delivery / download statistics.
 *
 * Admins, the event's creator and staff assigned to the event manage certificates.
 */
class EventCertificateService
{
    /** Most certificates sent in one request (each one renders a PDF and sends an email). */
    public const MAX_PER_SEND = 300;

    /** How long the download link in the email keeps working. */
    public const LINK_DAYS = 180;

    public function __construct(
        private readonly ParticipantCertificateService $certificates,
        private readonly UserNotificationService $notifications,
    ) {
    }

    public function isAdmin(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasAnyRole(['administrator', 'super-administrator', 'super-admin']);
    }

    public function canManage(User $user, Event $event): bool
    {
        return $this->isAdmin($user)
            || ((int) $event->created_by === (int) $user->id)
            || $event->staff()->whereKey($user->id)->exists();
    }

    /**
     * Attendees (present or late) with their certificate, newest name order.
     *
     * @return Collection<int, array{user: User, attendance: EventAttendanceRecord, certificate: ?EventCertificate}>
     */
    public function attendees(Event $event): Collection
    {
        $certificates = EventCertificate::where('event_id', $event->id)->get()->keyBy('user_id');

        return EventAttendanceRecord::with('user')
            ->where('event_id', $event->id)
            ->whereIn('attendance_status', ['present', 'late'])
            ->whereNotNull('user_id')
            ->get()
            ->filter(fn ($record) => $record->user)
            ->unique('user_id')
            ->map(fn ($record) => [
                'user' => $record->user,
                'attendance' => $record,
                'certificate' => $certificates->get($record->user_id),
            ])
            ->sortBy(fn ($row) => Str::lower($row['user']->name))
            ->values();
    }

    /**
     * @return array{attended:int, issued:int, emailed:int, failed:int, no_email:int, downloaded:int, downloads:int, download_rate:float, pending:int}
     */
    public function stats(Event $event, ?Collection $attendees = null): array
    {
        $attendees ??= $this->attendees($event);
        $certificates = EventCertificate::where('event_id', $event->id)->get();
        $attendeeIds = $attendees->map(fn ($row) => (int) $row['user']->id)->all();

        $emailed = $certificates->where('email_status', EventCertificate::EMAIL_SENT)->count();
        $downloaded = $certificates->filter(fn ($c) => $c->download_count > 0)->count();

        return [
            'attended' => count($attendeeIds),
            'issued' => $certificates->count(),
            'emailed' => $emailed,
            'failed' => $certificates->where('email_status', EventCertificate::EMAIL_FAILED)->count(),
            'no_email' => $certificates->where('email_status', EventCertificate::EMAIL_NO_ADDRESS)->count(),
            'downloaded' => $downloaded,
            'downloads' => (int) $certificates->sum('download_count'),
            'download_rate' => $certificates->count() > 0 ? round($downloaded / $certificates->count() * 100, 1) : 0.0,
            'pending' => $attendees->filter(fn ($row) => ! $row['certificate']?->sent_at)->count(),
        ];
    }

    /**
     * Issue (if needed) and send certificates to the given attendees.
     * Only people who attended the event (present or late) receive one.
     *
     * @param  iterable<int>  $userIds
     * @return array{sent:int, failed:int, no_email:int, skipped:int}
     */
    public function send(Event $event, iterable $userIds, User $by): array
    {
        $attendees = $this->attendees($event)->keyBy(fn ($row) => (int) $row['user']->id);
        $result = ['sent' => 0, 'failed' => 0, 'no_email' => 0, 'skipped' => 0];

        foreach (collect($userIds)->map(fn ($id) => (int) $id)->unique()->take(self::MAX_PER_SEND) as $userId) {
            $row = $attendees->get($userId);
            if (! $row || $row['user']->status !== 'active') {
                $result['skipped']++;
                continue;
            }

            $certificate = $this->issue($event, $row['user'], $row['attendance'], $by);
            $status = $this->deliver($event, $certificate, $row['user'], $by);
            $result[$status === EventCertificate::EMAIL_SENT ? 'sent' : ($status === EventCertificate::EMAIL_FAILED ? 'failed' : 'no_email')]++;
        }

        return $result;
    }

    public function issue(Event $event, User $user, ?EventAttendanceRecord $attendance, User $by): EventCertificate
    {
        $certificate = EventCertificate::firstOrCreate(
            ['event_id' => $event->id, 'user_id' => $user->id],
            [
                'event_attendance_record_id' => $attendance?->id,
                'certificate_code' => (string) Str::uuid(),
                'issued_at' => now(),
                'issued_by' => $by->id,
            ]
        );

        // A self-service certificate becomes staff-issued (always downloadable) once sent.
        if (! $certificate->issued_by) {
            $certificate->update(['issued_by' => $by->id]);
        }

        return $certificate->setRelation('event', $event)->setRelation('user', $user);
    }

    /** Email the PDF and post an in-app notice; returns the email status. */
    private function deliver(Event $event, EventCertificate $certificate, User $user, User $by): string
    {
        $title = 'Your certificate: '.$event->title;
        $message = "Thank you for participating in \"{$event->title}\". Your certificate of appreciation is attached as a PDF and is also available under My Certificates.";

        $this->notifications->sendToManySafely(
            [$user->id],
            'event_certificate',
            $title,
            $message,
            route('certificates.file.download', ['type' => 'event', 'id' => $certificate->id]),
            ['event_id' => $event->id, 'event_certificate_id' => $certificate->id]
        );

        $status = EventCertificate::EMAIL_NO_ADDRESS;
        $error = null;

        if (filled($user->email)) {
            try {
                Mail::to($user->email)->send(new SystemMail(
                    subjectLine: $title,
                    heading: 'Thank you for participating',
                    lines: [$message],
                    actionUrl: URL::temporarySignedRoute('events.certificates.download', now()->addDays(self::LINK_DAYS), ['certificate' => $certificate->id]),
                    actionLabel: 'Download certificate (PDF)',
                    greeting: 'Hello '.strtok((string) $user->name, ' '),
                    files: [[
                        'data' => $this->certificates->eventPdfBytes($certificate),
                        'name' => 'certificate-'.Str::slug($event->title).'.pdf',
                        'mime' => 'application/pdf',
                    ]],
                ));
                $status = EventCertificate::EMAIL_SENT;
            } catch (\Throwable $e) {
                report($e);
                $status = EventCertificate::EMAIL_FAILED;
                $error = Str::limit($e->getMessage(), 500);
            }
        }

        $certificate->forceFill([
            'sent_at' => now(),
            'sent_by' => $by->id,
            'send_count' => (int) $certificate->send_count + 1,
            'email_status' => $status,
            'email_error' => $error,
        ])->save();

        return $status;
    }
}
