<?php

namespace App\Services;

use App\Mail\SystemMail;
use App\Models\ParticipantAnnouncement;
use App\Models\User;
use App\Services\Import\LegacyLearningImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Emails people imported from the old learning site, a few at a time and never twice.
 * Someone who has already signed in, or who had an account before the import, is left out.
 */
class ParticipantAnnouncementService
{
    /** This many failures in a row means the mail server is refusing us, not that addresses are bad. */
    private const STOP_AFTER_FAILURES = 5;

    public static function ready(): bool
    {
        return Schema::hasTable('participant_announcements') && Schema::hasTable('participant_announcement_sends');
    }

    /** New accounts made by the import whose owner has not signed in yet. */
    public function audience(): Builder
    {
        return User::query()->where('user_type', 'participant')->whereIn('status', ['active', 'pending'])
            ->whereNull('last_login_at')->whereNotNull('email')
            ->whereIn('users.id', DB::table('migration_staging_records as r')
                ->join('migration_batches as b', 'b.id', '=', 'r.migration_batch_id')
                ->where('b.source_system', LegacyLearningImporter::SOURCE)->where('b.batch_name', 'like', LegacyLearningImporter::BATCH.' %')->where('b.status', 'completed')
                ->where('r.entity_type', 'user')->where('r.match_status', 'new')
                ->select('r.matched_user_id'));
    }

    public function waiting(ParticipantAnnouncement $announcement): Builder
    {
        return $this->audience()->whereNotExists(fn ($q) => $q->selectRaw('1')->from('participant_announcement_sends as s')
            ->whereColumn('s.user_id', 'users.id')->where('s.participant_announcement_id', $announcement->id));
    }

    public function stats(ParticipantAnnouncement $announcement): array
    {
        $sends = fn () => DB::table('participant_announcement_sends')->where('participant_announcement_id', $announcement->id);

        return [
            'waiting' => $this->waiting($announcement)->count(),
            'sent' => $sends()->where('status', 'sent')->count(),
            'failed' => $sends()->where('status', '!=', 'sent')->count(),
            'today' => $sends()->where('created_at', '>=', today())->count(),
            'signed_in' => User::whereNotNull('last_login_at')->whereIn('id', $sends()->where('status', 'sent')->select('user_id'))->count(),
        ];
    }

    /** Sends the next few, within today's limit. Returns how many were sent. */
    public function sendBatch(int $limit): int
    {
        $announcement = ParticipantAnnouncement::query()->oldest('id')->first();
        if ($announcement?->status !== 'sending') {
            return 0;
        }

        $announcement->update(['last_run_at' => now()]);
        $sends = fn () => DB::table('participant_announcement_sends')->where('participant_announcement_id', $announcement->id);
        $left = min($limit, $announcement->per_day - $sends()->where('created_at', '>=', today())->count());
        $sent = $failures = 0;

        foreach ($left > 0 ? $this->waiting($announcement)->orderBy('id')->limit($left)->get() : [] as $person) {
            // Someone may press Pause while a batch is going out.
            if ($announcement->fresh()?->status !== 'sending') {
                return $sent;
            }

            // Recorded before sending: a crash or a second run never emails someone twice.
            $mine = fn () => $sends()->where('user_id', $person->id);
            if (! DB::table('participant_announcement_sends')->insertOrIgnore([
                'participant_announcement_id' => $announcement->id, 'user_id' => $person->id, 'status' => 'sending', 'created_at' => now(),
            ])) {
                continue;
            }

            try {
                $this->deliver($person, $announcement);
            } catch (Throwable $e) {
                $mine()->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)]);
                if (++$failures >= self::STOP_AFTER_FAILURES) {
                    $announcement->update(['status' => 'paused', 'paused_reason' => self::STOP_AFTER_FAILURES.' emails in a row could not be sent. Check the email settings or your host\'s sending limit, then try the failed ones again.']);

                    return $sent;
                }

                continue;
            }

            $mine()->update(['status' => 'sent']);
            $failures = 0;
            $sent++;
        }

        if (! $this->waiting($announcement)->exists()) {
            $announcement->update(['status' => 'finished']);
        }

        return $sent;
    }

    public function deliver(User $person, ParticipantAnnouncement $announcement, string $prefix = ''): void
    {
        Mail::to($person->email)->send(new SystemMail(
            subjectLine: $prefix.$announcement->subject,
            heading: $announcement->subject,
            lines: array_values(array_filter(array_map('trim', preg_split('/\R/', $announcement->body)))),
            actionUrl: route('password.request'),
            actionLabel: 'Set your password',
            greeting: 'Hello '.strtok(trim((string) $person->name), ' '),
            footer: 'You received this email because you registered on WITU\'s earlier learning site.',
        ));
    }
}
