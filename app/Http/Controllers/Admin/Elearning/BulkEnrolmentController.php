<?php

namespace App\Http\Controllers\Admin\Elearning;

use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Services\EnrolmentService;
use App\Models\User;
use App\Observers\LearningNotificationObserver;
use App\Services\UserNotificationService;
use App\Support\BranchScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkEnrolmentController extends Controller
{
    /**
     * CSV columns supported by the importer.
     *
     * id / created_at / updated_at are included in the downloadable template
     * because they are table columns, but they are intentionally ignored on
     * import to avoid primary-key collisions and forged audit timestamps.
     *
     * email is an import helper, not an enrolments table column. It lets an
     * administrator identify a participant without looking up user_id.
     */
    private const CSV_HEADERS = [
        'id',
        'course_id',
        'user_id',
        'email',
        'participant_code',
        'cohort_id',
        'status',
        'enrolled_at',
        'started_at',
        'completed_at',
        'progress_percent',
        'final_score',
        'created_at',
        'updated_at',
    ];

    private const ALLOWED_STATUSES = [
        'enrolled',
        'in_progress',
        'completed',
        'withdrawn',
        'failed',
    ];

    public function create()
    {
        $perPage = (int) request('per_page', 25);

        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        // Program Officers only see participants at their own branches.
        $participants = BranchScope::scopeUsers(User::query(), request()->user())
            ->where('user_type', 'participant')
            ->where('status', 'active')
            ->when($search = trim((string) request('p_search')), function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('participant_code', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage, ['*'], 'p')
            ->withQueryString();

        return view('admin.elearning.bulk-enrolment.create', [
            'courses' => Course::query()->orderBy('title')->get(),
            'cohorts' => BranchScope::scopeCohorts(Cohort::query(), request()->user())->orderBy('name')->get(),
            'participants' => $participants,
            'stats' => [
                'courses' => Course::count(),
                'participants' => BranchScope::scopeUsers(User::where('user_type', 'participant'), request()->user())->count(),
                'enrolments' => BranchScope::scopeEnrolments(Enrolment::query(), request()->user())->count(),
                'completed' => BranchScope::scopeEnrolments(Enrolment::where('status', 'completed'), request()->user())->count(),
            ],
        ]);
    }

    public function enrollSelected(Request $request)
    {
        $data = $request->validate([
            'course_id' => ['required', 'exists:courses,id'],
            'cohort_id' => ['nullable', 'exists:cohorts,id'],
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $userIds = collect($data['user_ids'])->unique()->values();
        $service = app(EnrolmentService::class);
        $course = Course::findOrFail($data['course_id']);
        $cohortId = $data['cohort_id'] ? (int) $data['cohort_id'] : null;

        // Program Officers enrol participants at their own branches into their branches' cohorts.
        if (BranchScope::isLimited($request->user())) {
            abort_unless(BranchScope::coversCohort($request->user(), $cohortId), 403, 'That cohort does not run at a branch assigned to you.');
            $userIds = BranchScope::scopeUsers(User::query()->whereKey($userIds->all()), $request->user())->pluck('id')->values();
        }

        [$created, $updated, $conflicts] = DB::transaction(function () use ($data, $userIds, $service, $course, $cohortId) {
            $created = 0;
            $updated = 0;
            $conflicts = [];

            foreach ($userIds as $userId) {
                $enrolment = Enrolment::query()->firstOrNew([
                    'course_id' => $data['course_id'],
                    'user_id' => $userId,
                ]);

                $wasNew = ! $enrolment->exists;

                // One chosen course per cohort: skip participants already on another course.
                $targetCohort = $cohortId ?? $enrolment->cohort_id;
                if ($service->conflictingEnrolment((int) $userId, $course, $targetCohort, $enrolment->id)) {
                    $conflicts[] = $userId;
                    continue;
                }

                $payload = ['status' => 'enrolled'];

                if ($data['cohort_id']) {
                    $payload['cohort_id'] = $data['cohort_id'];
                }

                if ($wasNew) {
                    $payload['enrolled_at'] = now();
                    $payload['progress_percent'] = 0;
                }

                $enrolment->fill($payload);
                $enrolment->save();

                if ($wasNew && $enrolment->user) {
                    $service->enrolCompulsory($enrolment->user, $course, $enrolment->cohort_id);
                }

                $wasNew ? $created++ : $updated++;
            }

            return [$created, $updated, $conflicts];
        });

        $message = "{$created} participant(s) enrolled.";

        if ($updated > 0) {
            $message .= " {$updated} existing enrolment(s) updated.";
        }

        if ($conflicts) {
            $message .= ' '.count($conflicts).' skipped because they are already enrolled in another course in this cohort (only one course per cohort; compulsory courses excepted).';
        }

        return back()->with('success', $message);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');

            // Excel-friendly UTF-8 CSV.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, self::CSV_HEADERS);

            // Example row. System-managed columns are left blank.
            fputcsv($handle, [
                '',                         // id - ignored
                '1',                        // course_id
                '',                         // user_id
                'participant@example.com',  // email helper
                '',                         // participant_code helper, e.g. EH26-000123
                '',                         // cohort_id
                'enrolled',                 // status
                date('Y-m-d H:i:s'),        // enrolled_at
                '',                         // started_at
                '',                         // completed_at
                '0',                        // progress_percent
                '',                         // final_score
                '',                         // created_at - ignored
                '',                         // updated_at - ignored
            ]);

            fclose($handle);
        }, 'elevateher360_bulk_enrolment_full_template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function store(Request $request, UserNotificationService $notifications)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'cohort_id' => ['nullable', 'exists:cohorts,id'],
        ]);

        $path = $request->file('file')->getRealPath();
        $handle = fopen($path, 'r');

        if (! $handle) {
            throw ValidationException::withMessages([
                'file' => 'The CSV file could not be opened.',
            ]);
        }

        $header = fgetcsv($handle);

        if (! $header) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => 'The CSV file is empty.',
            ]);
        }

        // Remove UTF-8 BOM and normalise headers.
        $header = array_map(function ($value) {
            $value = trim((string) $value);
            $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);

            return strtolower($value);
        }, $header);

        $unknown = array_values(array_diff(
            $header,
            self::CSV_HEADERS
        ));

        if ($unknown) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => 'Unknown CSV column(s): '.implode(', ', $unknown).'. Please use the downloadable template.',
            ]);
        }

        if (! array_intersect(['user_id', 'email', 'participant_code'], $header)) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => 'The CSV must contain user_id, email or participant_code.',
            ]);
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = [];
        $rowNumber = 1;
        $toNotify = [];

        while (($values = fgetcsv($handle)) !== false) {
            $rowNumber++;

            // Ignore completely blank rows.
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $values = array_pad($values, count($header), null);
            $row = array_combine($header, array_slice($values, 0, count($header)));

            try {
                // Per-row notifications are muted; they are sent in batches after the import.
                [$result, $enrolment] = LearningNotificationObserver::withoutNotifications(fn () => DB::transaction(function () use ($row, $data) {
                    $user = $this->resolveUser($row);

                    $courseId = $this->nullableInt($row['course_id'] ?? null)
                        ?? ($data['course_id'] ?? null);

                    if (! $courseId || ! Course::whereKey($courseId)->exists()) {
                        throw ValidationException::withMessages([
                            'course_id' => 'A valid course_id is required.',
                        ]);
                    }

                    $cohortId = $this->nullableInt($row['cohort_id'] ?? null);

                    if ($cohortId === null) {
                        $cohortId = $data['cohort_id'] ?? null;
                    }

                    if ($cohortId !== null && ! Cohort::whereKey($cohortId)->exists()) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'The cohort_id does not exist.',
                        ]);
                    }

                    if (! BranchScope::coversCohort(auth()->user(), $cohortId)) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'That cohort does not run at a branch assigned to you.',
                        ]);
                    }

                    $status = trim((string) ($row['status'] ?? '')) ?: 'enrolled';

                    if (! in_array($status, self::ALLOWED_STATUSES, true)) {
                        throw ValidationException::withMessages([
                            'status' => 'Status must be one of: '.implode(', ', self::ALLOWED_STATUSES).'.',
                        ]);
                    }

                    $progress = $this->nullableDecimal($row['progress_percent'] ?? null);

                    if ($progress === null) {
                        $progress = 0.00;
                    }

                    if ($progress < 0 || $progress > 100) {
                        throw ValidationException::withMessages([
                            'progress_percent' => 'Progress percent must be between 0 and 100.',
                        ]);
                    }

                    $finalScore = $this->nullableDecimal($row['final_score'] ?? null);

                    if ($finalScore !== null && ($finalScore < 0 || $finalScore > 100)) {
                        throw ValidationException::withMessages([
                            'final_score' => 'Final score must be between 0 and 100.',
                        ]);
                    }

                    $payload = [
                        'cohort_id' => $cohortId,
                        'status' => $status,
                        'enrolled_at' => $this->nullableDate($row['enrolled_at'] ?? null) ?? now(),
                        'started_at' => $this->nullableDate($row['started_at'] ?? null),
                        'completed_at' => $this->nullableDate($row['completed_at'] ?? null),
                        'progress_percent' => $progress,
                        'final_score' => $finalScore,
                    ];

                    $enrolment = Enrolment::query()->firstOrNew([
                        'course_id' => $courseId,
                        'user_id' => $user->id,
                    ]);

                    $wasNew = ! $enrolment->exists;

                    // One chosen course per cohort (compulsory courses excepted).
                    if (! in_array($status, EnrolmentService::INACTIVE_STATUSES, true)) {
                        app(EnrolmentService::class)->assertCanEnrol($user, (int) $courseId, $cohortId, $enrolment->id);
                    }

                    $enrolment->fill($payload);
                    $enrolment->save();

                    if ($wasNew) {
                        app(EnrolmentService::class)->enrolCompulsory($user, Course::find($courseId), $cohortId);
                    }

                    return [$wasNew ? 'created' : 'updated', $enrolment];
                }));

                if ($result === 'created' || $enrolment->wasChanged('status')) {
                    $toNotify[] = [$result, $enrolment];
                }

                if ($result === 'created') {
                    $created++;
                } else {
                    $updated++;
                }
            } catch (\Throwable $e) {
                $skipped++;

                $message = $e instanceof ValidationException
                    ? collect($e->errors())->flatten()->first()
                    : $e->getMessage();

                $failed[] = "Row {$rowNumber}: {$message}";
            }
        }

        fclose($handle);

        $this->notifyEnrolments($toNotify, $notifications);

        $message ="{$created} enrolment(s) created, {$updated} updated";

        if ($skipped > 0) {
            $message .= ", {$skipped} row(s) skipped";
        }

        return back()
            ->with('success', $message.'.')
            ->with('bulk_import_errors', array_slice($failed, 0, 50));
    }

    /**
     * Send one batched notification per course/event/status group. A failure is
     * reported and never fails the import.
     *
     * @param  array<int, array{0: string, 1: Enrolment}>  $items
     */
    private function notifyEnrolments(array $items, UserNotificationService $notifications): void
    {
        try {
            collect($items)
                ->groupBy(fn (array $item) => $item[1]->course_id.'|'.$item[0].'|'.$item[1]->status)
                ->each(function ($group) use ($notifications): void {
                    [$event, $enrolment] = $group->first();
                    $content = LearningNotificationObserver::enrolmentContent($enrolment, $event);

                    if (! $content) {
                        return;
                    }

                    unset($content[4]['enrolment_id']);
                    $content[4]['bulk'] = true;

                    $notifications->sendToManySafely(
                        $group->map(fn (array $item) => $item[1]->user_id),
                        ...$content
                    );
                });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function resolveUser(array $row): User
    {
        $userId = $this->nullableInt($row['user_id'] ?? null);
        $email = trim((string) ($row['email'] ?? ''));

        $user = null;

        if ($userId) {
            $user = User::find($userId);
        }

        if (! $user && $email !== '') {
            $user = User::where('email', $email)->first();
        }

        $code = strtoupper(trim((string) ($row['participant_code'] ?? '')));

        if (! $user && $code !== '') {
            $user = User::where('participant_code', $code)->first();
            $user ??= User::whereHas('participantIdAliases', fn ($q) => $q->where('alias', $code))->first();
        }

        if (! $user) {
            throw ValidationException::withMessages([
                'user_id' => 'Participant not found using the supplied user_id, email or participant_code.',
            ]);
        }

        if (! BranchScope::coversUser(auth()->user(), $user)) {
            throw ValidationException::withMessages([
                'user_id' => 'This participant is not at a branch assigned to you.',
            ]);
        }

        return $user;
    }

    private function nullableInt(mixed $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (! ctype_digit($value)) {
            throw ValidationException::withMessages([
                'csv' => "Expected an integer but received '{$value}'.",
            ]);
        }

        return (int) $value;
    }

    private function nullableDecimal(mixed $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                'csv' => "Expected a number but received '{$value}'.",
            ]);
        }

        return (float) $value;
    }

    private function nullableDate(mixed $value): ?Carbon
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'csv' => "Invalid date/time '{$value}'. Use YYYY-MM-DD or YYYY-MM-DD HH:MM:SS.",
            ]);
        }
    }
}
