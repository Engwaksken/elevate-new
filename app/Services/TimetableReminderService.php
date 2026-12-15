<?php

namespace App\Services;

use App\Models\Enrolment;
use App\Models\CourseTimeSlot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TimetableReminderService
{
    public function sendDue(): int
    {
        $now = now()->utc(); $sent = 0;
        $ids = CourseTimeSlot::where('status', 'scheduled')->whereHas('course', fn ($q) => $q->where('status', 'published'))
            ->where('starts_at', '>', $now)->where('starts_at', '<=', $now->copy()->addMinutes(10))->pluck('id');
        foreach ($ids as $id) {
            $sent += DB::transaction(function () use ($id, $now) {
                $slot = CourseTimeSlot::whereKey($id)->lockForUpdate()->first();
                if (! $slot || $slot->status !== 'scheduled' || ! $slot->course || $slot->course->status !== 'published'
                    || $slot->starts_at->lessThanOrEqualTo($now) || $slot->starts_at->greaterThan($now->copy()->addMinutes(10))) return 0;
                $course = $slot->course;
                $participants = $course->enrolments()->active()->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'completed'))
                    ->when($slot->cohort_id, fn ($q) => $q->where('cohort_id', $slot->cohort_id))->whereHas('user', fn ($q) => $q->where('user_type', 'participant')->where('status', 'active'))
                    ->get(['user_id', 'cohort_id'])
                    // Only participants of the branch the session was set for.
                    ->filter(fn ($e) => $slot->isForParticipant((int) $e->user_id, $e->cohort_id ? (int) $e->cohort_id : null))
                    ->pluck('user_id');
                $trainers = $course->instructors()->where('user_type', 'staff')->pluck('users.id');
                $users = User::where('status', 'active')->whereIn('id', $participants->merge($trainers)->unique())->get();
                $count = 0;
                foreach ($users as $user) {
                    $claimed = DB::table('timetable_reminder_deliveries')->insertOrIgnore(['course_time_slot_id' => $slot->id, 'user_id' => $user->id, 'starts_at' => $slot->starts_at->format('Y-m-d H:i:s'), 'sent_at' => $now]);
                    if (! $claimed) continue;
                    $time = $slot->starts_at->setTimezone($slot->timezone)->format('H:i');
                    $url = $user->isStaff() ? route('admin.elearning.timetable.index', ['course_id' => $course->id]) : route('learning.course.dashboard', $course);
                    app(UserNotificationService::class)->send($user, 'course_timetable_reminder', 'Upcoming course session',
                        $course->title.' - '.$slot->title.' starts at '.$time.' ('.$slot->timezone.') in about '.max(1, (int) ceil($now->diffInSeconds($slot->starts_at) / 60)).' minutes.'.($slot->venue ? ' Venue: '.$slot->venue : ''),
                        $url, ['course_id' => $course->id, 'slot_id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601String(), 'destination' => 'learning']);
                    $count++;
                }
                return $count;
            }, 5);
        }
        return $sent;
    }

    public function forParticipant(User $user): array
    {
        return CourseTimeSlot::where('status', 'scheduled')->where('starts_at', '>', now()->utc())
            // Whole-course sessions, or her cohort's on that course.
            ->where(fn ($q) => $q->whereNull('course_time_slots.cohort_id')
                ->orWhereExists(fn ($e) => $e->from('enrolments')->where('enrolments.user_id', $user->id)
                    ->whereColumn('enrolments.course_id', 'course_time_slots.course_id')
                    ->whereColumn('enrolments.cohort_id', 'course_time_slots.cohort_id')))
            ->whereHas('course', fn ($q) => $q->where('status', 'published')->whereHas('enrolments', fn ($e) => $e->active()->where('user_id', $user->id)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'completed'))))
            ->orderBy('starts_at')->get()
            ->filter(fn ($slot) => $slot->isForParticipant((int) $user->id, Enrolment::cohortIdFor((int) $user->id, (int) $slot->course_id)))
            ->values()->map(fn ($slot) => [
                'type' => 'timetable_lesson', 'source_id' => $slot->id, 'course_id' => $slot->course_id,
                'title' => $slot->title, 'message' => 'Your course session starts in 10 minutes.',
                'scheduled_at' => $slot->starts_at->toIso8601String(), 'destination' => 'learning',
            ])->all();
    }
}
