<?php

namespace App\Services\Import;

use App\Models\Branch;
use App\Models\Certificate;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\MigrationBatch;
use App\Models\MigrationStagingRecord;
use App\Models\ParticipantIdAlias;
use App\Models\Profile;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use App\Services\EnrolmentIdentityService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Brings the participants, courses, branches, cohorts, enrolments and
 * certificates of the old learning site into a programme, from the prepared CSVs.
 *
 *  - Everything runs in one transaction with model events off, so nobody is
 *    notified, and a trial run (or any problem) leaves nothing behind.
 *  - Records already here are matched and never overwritten; blank profile
 *    fields are the only thing filled in. It is safe to run again.
 *  - Every source row is kept in migration_staging_records with the ID it became.
 *  - New accounts are "pending": the first sign-in activates them, and until
 *    then they are left out of greetings to active people.
 */
class LegacyLearningImporter
{
    public const SOURCE = 'elearning';
    public const BATCH = 'Old learning site';
    public const ENROLMENT_SOURCE = 'legacy_learning';

    /** File => columns it must have. */
    private const FILES = [
        '1_branches.csv' => ['old_branch_id', 'old_name', 'location', 'match_existing_branch', 'suggested_code'],
        '2_courses.csv' => ['old_course_id', 'title', 'old_code', 'old_status'],
        '3_cohorts.csv' => ['old_intake_id', 'name', 'old_branch_id', 'start_date', 'end_date'],
        '4_participants.csv' => ['old_unique_id', 'student_no', 'given_name', 'surname', 'other_name', 'email', 'email_was_verified', 'phone', 'gender', 'date_of_birth', 'country', 'is_pwd', 'old_branch_id', 'registered_at'],
        '5_enrolments.csv' => ['old_registration_id', 'old_unique_id', 'old_course_id', 'old_intake_id', 'status', 'enrolled_at', 'completed_on'],
        '6_certificates.csv' => ['certificate_no', 'old_unique_id', 'old_course_id', 'old_intake_id', 'name_on_certificate', 'completed_on', 'issued_at'],
    ];

    /** @var array<string, array{new: int, matched: int, skipped: int}> */
    private array $counts = [];
    /** Problems stop the import. @var list<array{file: string, record: string, message: string}> */
    private array $problems = [];
    /** Things staff should know, which do not stop it. */
    private array $notes = [];
    private array $staging = [];
    /** entity => old ID => new ID */
    private array $map = [];
    /** Mapping saved by earlier runs. */
    private array $earlier = [];
    private array $cohorts = [];
    private Programme $programme;
    private MigrationBatch $batch;

    public function __construct(private readonly EnrolmentIdentityService $identity) {}

    /** @return array{counts: array, problems: array, notes: array, saved: bool} */
    public function run(string $folder, string $programme, bool $commit): array
    {
        $this->counts = $this->problems = $this->notes = $this->staging = $this->map = $this->earlier = $this->cohorts = [];
        $rows = $this->read($folder);
        $this->programme = $this->findProgramme($programme);

        DB::beginTransaction();

        try {
            Model::withoutEvents(function () use ($rows, $folder) {
                $this->loadEarlierRuns();
                $this->batch = MigrationBatch::create([
                    'source_system' => self::SOURCE, 'batch_name' => self::BATCH.' '.now()->format('Y-m-d H:i'),
                    'source_file' => basename($folder), 'status' => 'processing',
                ]);

                $this->each($rows, '1_branches.csv', 'branch', 'old_branch_id', $this->branch(...));
                $this->each($rows, '2_courses.csv', 'course', 'old_course_id', $this->course(...));
                $this->each($rows, '3_cohorts.csv', 'cohort', 'old_intake_id', $this->cohort(...));
                $this->each($rows, '4_participants.csv', 'user', 'old_unique_id', $this->participant(...));
                $this->each($rows, '5_enrolments.csv', 'enrolment', 'old_registration_id', $this->enrolment(...));
                $this->each($rows, '6_certificates.csv', 'certificate', 'certificate_no', $this->certificate(...));
                $this->flushStaging();

                $total = array_sum(array_map('count', $rows));
                $skipped = array_sum(array_column($this->counts, 'skipped'));
                $this->batch->update([
                    'total_rows' => $total, 'processed_rows' => $total, 'failed_rows' => $skipped,
                    'successful_rows' => $total - $skipped, 'status' => 'completed',
                ]);
            });

            $save = $commit && $this->problems === [];
            $save ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['counts' => $this->counts, 'problems' => $this->problems, 'notes' => $this->notes, 'saved' => $save];
    }

    /* ------------------------------------------------------------ Records */

    private function branch(array $row): array
    {
        $names = array_filter([$row['match_existing_branch'], $row['old_name']]);
        foreach ($names as $name) {
            if ($found = Branch::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()) {
                return [$found->id, 'matched'];
            }
        }

        $code = $row['suggested_code'] ?: null;
        if ($code && Branch::where('code', $code)->exists()) {
            throw new RuntimeException("Another branch already uses the code {$code}. Put its name in match_existing_branch, or change suggested_code.");
        }

        return [Branch::create(['name' => $row['match_existing_branch'] ?: $row['old_name'], 'code' => $code, 'district' => $row['location'] ?: null, 'country' => 'Uganda', 'is_active' => true])->id, 'new'];
    }

    private function course(array $row): array
    {
        $found = Course::whereRaw('LOWER(title) = ?', [mb_strtolower($row['title'])])->get();
        if ($match = $found->firstWhere('programme_id', $this->programme->id) ?? $found->first()) {
            $this->notes[] = $this->entry('2_courses.csv', $row['title'], "Joins the existing course \"{$match->title}\" (ID {$match->id}, {$match->status}).");

            return [$match->id, 'matched'];
        }

        // A draft is not offered to anyone until staff publish it.
        $course = Course::create([
            'programme_id' => $this->programme->id, 'title' => $row['title'],
            'code' => $row['old_code'] && ! Course::withTrashed()->where('code', $row['old_code'])->exists() ? $row['old_code'] : null,
            'status' => $row['old_status'] === 'active' ? 'draft' : 'archived',
        ]);

        return [$course->id, 'new'];
    }

    private function cohort(array $row): array
    {
        $branch = $row['old_branch_id'] === '' ? null : $this->need('branch', $row['old_branch_id']);
        $found = Cohort::where('programme_id', $this->programme->id)->where('branch_id', $branch)->where('name', $row['name'])->first();
        if ($found) {
            return [$found->id, 'matched'];
        }

        $cohort = Cohort::create([
            'programme_id' => $this->programme->id, 'branch_id' => $branch, 'name' => $row['name'], 'status' => 'completed',
            'start_date' => $this->date($row['start_date']), 'end_date' => $this->date($row['end_date']),
        ]);
        if ($branch) {
            $cohort->branches()->syncWithoutDetaching([$branch]);
        }

        return [$cohort->id, 'new'];
    }

    private function participant(array $row): array
    {
        $email = mb_strtolower($row['email']);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("\"{$row['email']}\" is not a valid email address.");
        }
        if ($row['gender'] !== '' && ! in_array($row['gender'], ['female', 'male', 'other', 'prefer_not_to_say'], true)) {
            throw new RuntimeException("\"{$row['gender']}\" is not a gender the system accepts.");
        }
        if (mb_strlen($row['phone']) > 30) {
            throw new RuntimeException('The phone number is too long.');
        }

        $profile = array_filter([
            'branch_id' => $row['old_branch_id'] === '' ? null : $this->need('branch', $row['old_branch_id']),
            'surname' => $row['surname'], 'given_name' => $row['given_name'], 'other_name' => $row['other_name'],
            'gender' => $row['gender'], 'date_of_birth' => $this->date($row['date_of_birth']), 'country' => $row['country'],
        ], fn ($value) => $value !== null && $value !== '');
        $legacy = array_diff_key($row, $profile + ['email' => 1, 'phone' => 1]);
        $number = mb_strtoupper($row['student_no']);
        $usable = (bool) preg_match('#^\d{2}/[A-Z]+/\d+$#', $number);

        if ($user = User::whereRaw('LOWER(email) = ?', [$email])->first()) {
            if (! $user->isParticipant()) {
                $this->notes[] = $this->entry('4_participants.csv', $row['old_unique_id'], "The email belongs to a {$user->user_type} account (ID {$user->id}); the learning history was added to it.");
            }
            $current = $user->profile ?? new Profile(['user_id' => $user->id]);
            foreach ($profile as $field => $value) {
                if (blank($current->{$field})) {
                    $current->{$field} = $value;
                }
            }
            $current->metadata = ($current->metadata ?? []) + ['legacy_learning' => $legacy];
            $current->save();
            if (blank($user->phone) && $row['phone'] !== '') {
                $user->forceFill(['phone' => $row['phone']])->save();
            }
            // Their current ID stays; the old number still finds them.
            if ($usable && $user->participant_code !== $number && ! $this->numberTaken($number)) {
                ParticipantIdAlias::create(['user_id' => $user->id, 'alias' => $number]);
            }

            return [$user->id, 'matched'];
        }

        if ($usable && $this->numberTaken($number)) {
            throw new RuntimeException("The student number {$number} already belongs to someone else in this system.");
        }

        $registered = $this->dateTime($row['registered_at']) ?? now();
        $user = new User;
        $user->timestamps = false;
        $user->forceFill([
            'name' => Str::squish($row['given_name'].' '.$row['surname']), 'email' => $email, 'phone' => $row['phone'] ?: null,
            'user_type' => 'participant', 'status' => 'pending', 'password' => $this->unusablePassword(),
            'email_verified_at' => $row['email_was_verified'] === '1' ? $registered : null,
            'participant_code' => $usable ? $number : null, 'created_at' => $registered, 'updated_at' => now(),
        ])->save();
        if (! $usable) {
            $user->forceFill(['participant_code' => sprintf('EH%s-%06d', $registered->format('y'), $user->id)])->save();
        }

        Profile::create($profile + [
            'user_id' => $user->id, 'is_pwd' => $row['is_pwd'] === '1', 'preferred_language' => 'en',
            'metadata' => ['legacy_learning' => $legacy],
        ]);
        if ($role = $this->studentRole()) {
            $user->roles()->syncWithoutDetaching([$role]);
        }

        return [$user->id, 'new'];
    }

    private function enrolment(array $row): array
    {
        $user = $this->need('user', $row['old_unique_id']);
        $course = $this->need('course', $row['old_course_id']);
        $cohort = $row['old_intake_id'] === '' ? null : $this->need('cohort', $row['old_intake_id']);
        if (! in_array($row['status'], ['enrolled', 'in_progress', 'completed', 'withdrawn', 'failed'], true)) {
            throw new RuntimeException("\"{$row['status']}\" is not an enrolment status.");
        }

        if ($found = Enrolment::where('user_id', $user)->where('course_id', $course)->first()) {
            if ($found->source_type !== self::ENROLMENT_SOURCE) {
                $this->notes[] = $this->entry('5_enrolments.csv', $row['old_registration_id'], "This person already has an enrolment on the course (ID {$found->id}, {$found->status}); it was left as it is. Old status: {$row['status']}.");
            }

            return [$found->id, 'matched'];
        }

        $enrolled = $this->dateTime($row['enrolled_at']) ?? throw new RuntimeException('The enrolment date is missing.');
        $enrolment = new Enrolment;
        $enrolment->timestamps = false;
        $enrolment->forceFill([
            'user_id' => $user, 'course_id' => $course, 'cohort_id' => $cohort, 'status' => $row['status'],
            'enrolled_at' => $enrolled, 'completed_at' => $this->date($row['completed_on']),
            'progress_percent' => $row['status'] === 'completed' ? 100 : 0,
            'source_type' => self::ENROLMENT_SOURCE, 'source_id' => (int) $row['old_registration_id'],
            'created_at' => $enrolled, 'updated_at' => now(),
        ]);
        // Model events are off, so the code the model would allocate is set here.
        $enrolment->enrolment_code = $this->identity->allocate($enrolment);
        $enrolment->save();
        $this->link($course, $cohort);

        return [$enrolment->id, 'new'];
    }

    private function certificate(array $row): array
    {
        $user = $this->need('user', $row['old_unique_id']);
        $course = $this->need('course', $row['old_course_id']);

        if ($found = Certificate::where('certificate_number', $row['certificate_no'])->first()) {
            if ((int) $found->user_id !== $user) {
                throw new RuntimeException('This certificate number already belongs to someone else.');
            }

            return [$found->id, 'matched'];
        }
        if ($found = Certificate::where('user_id', $user)->where('course_id', $course)->first()) {
            $this->notes[] = $this->entry('6_certificates.csv', $row['certificate_no'], "Not added: this person already has certificate {$found->certificate_number} for the course. The old details are kept in the migration records.");

            return [$found->id, 'skipped'];
        }

        $cohort = $row['old_intake_id'] === '' ? null : Cohort::find($this->need('cohort', $row['old_intake_id']));
        $certificate = new Certificate;
        $certificate->timestamps = false;
        $certificate->forceFill([
            'user_id' => $user, 'course_id' => $course, 'certificate_number' => $row['certificate_no'],
            'recipient_name' => $row['name_on_certificate'] ?: null,
            'issued_on' => $this->date($row['completed_on']) ?? throw new RuntimeException('The completion date is missing.'),
            'period_start' => $cohort?->start_date, 'period_end' => $cohort?->end_date,
            'verification_token' => (string) Str::uuid(),
            'created_at' => $this->dateTime($row['issued_at']) ?? now(), 'updated_at' => now(),
        ])->save();

        return [$certificate->id, 'new'];
    }

    /* ------------------------------------------------------------ Helpers */

    private function each(array $rows, string $file, string $entity, string $key, callable $import): void
    {
        $this->counts[$entity] = ['new' => 0, 'matched' => 0, 'skipped' => 0];
        $class = ['branch' => Branch::class, 'course' => Course::class, 'cohort' => Cohort::class, 'user' => User::class,
            'enrolment' => Enrolment::class, 'certificate' => Certificate::class][$entity];

        foreach ($rows[$file] as $row) {
            $old = $row[$key];
            try {
                if ($old === '') {
                    throw new RuntimeException("The column {$key} is empty.");
                }
                if (isset($this->map[$entity][$old])) {
                    throw new RuntimeException("{$key} is in the file more than once.");
                }
                // Already brought in by an earlier run, even if it was renamed or re-emailed since.
                $known = $this->earlier[$entity][$old] ?? null;
                if ($known && $class::whereKey($known)->exists()) {
                    $this->map[$entity][$old] = $known;
                    $this->counts[$entity]['matched']++;

                    continue;
                }

                [$id, $result] = $import($row);
                $this->map[$entity][$old] = (int) $id;
                $this->counts[$entity][$result]++;
                $this->stage($file, $entity, $old, $row, (int) $id, $result);
            } catch (RuntimeException $e) {
                // Database errors are RuntimeExceptions too, and must stop the run.
                if ($e instanceof \PDOException) {
                    throw $e;
                }
                $this->problems[] = $this->entry($file, $old, $e->getMessage());
            }
        }
    }

    private function need(string $entity, string $old): int
    {
        return $this->map[$entity][$old]
            ?? throw new RuntimeException("The {$entity} with old ID \"{$old}\" is not in the files, or has a problem of its own.");
    }

    private function link(int $course, ?int $cohort): void
    {
        if (! $cohort || isset($this->cohorts["{$course}-{$cohort}"])) {
            return;
        }
        $this->cohorts["{$course}-{$cohort}"] = true;
        $model = Course::find($course);
        $model->cohorts()->syncWithoutDetaching([$cohort]);
        if ($branch = Cohort::whereKey($cohort)->value('branch_id')) {
            $model->branches()->syncWithoutDetaching([$branch]);
        }
    }

    private function stage(string $file, string $entity, string $old, array $row, int $id, string $result): void
    {
        if ($entity === 'user') {
            $row = ['name' => Str::squish($row['given_name'].' '.$row['surname'])] + $row;
        }
        $this->staging[] = [
            'migration_batch_id' => $this->batch->id, 'source_table' => $file, 'source_record_id' => $old, 'entity_type' => $entity,
            'source_payload' => json_encode($row, JSON_UNESCAPED_UNICODE), 'normalised_payload' => json_encode(['target_id' => $id, 'result' => $result]),
            'match_status' => $result, 'matched_user_id' => match ($entity) {
                'user' => $id,
                'enrolment', 'certificate' => $this->map['user'][$row['old_unique_id']],
                default => null,
            },
            'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        if (count($this->staging) >= 200) {
            $this->flushStaging();
        }
    }

    private function flushStaging(): void
    {
        if ($this->staging) {
            MigrationStagingRecord::insert($this->staging);
            $this->staging = [];
        }
    }

    private function loadEarlierRuns(): void
    {
        $batches = MigrationBatch::where('source_system', self::SOURCE)->where('batch_name', 'like', self::BATCH.' %')->pluck('id');
        DB::table('migration_staging_records')->whereIn('migration_batch_id', $batches)->orderBy('id')
            ->select(['id', 'entity_type', 'source_record_id', 'normalised_payload'])
            ->chunk(1000, function ($records) {
                foreach ($records as $record) {
                    $this->earlier[$record->entity_type][$record->source_record_id] = json_decode($record->normalised_payload, true)['target_id'] ?? null;
                }
            });
    }

    private function numberTaken(string $number): bool
    {
        return User::where('participant_code', $number)->exists() || ParticipantIdAlias::where('alias', $number)->exists();
    }

    private ?string $password = null;

    /** Nobody knows this password: each person chooses their own through "Forgot password". */
    private function unusablePassword(): string
    {
        return $this->password ??= Hash::make(Str::random(64));
    }

    private int|false|null $role = null;

    private function studentRole(): int|false
    {
        return $this->role ??= (Role::where('slug', 'student')->value('id') ?? false);
    }

    private function findProgramme(string $programme): Programme
    {
        $found = Programme::whereRaw('UPPER(code) = ?', [mb_strtoupper($programme)])->get();
        if ($found->isEmpty()) {
            $found = Programme::whereRaw('UPPER(name) = ?', [mb_strtoupper($programme)])->get();
        }
        if ($found->count() !== 1) {
            throw new RuntimeException($found->isEmpty()
                ? "No programme has the code or name \"{$programme}\". Use --programme= with the right one."
                : "More than one programme matches \"{$programme}\". Use --programme= with its code.");
        }
        if (blank($found->first()->code)) {
            throw new RuntimeException("The programme \"{$found->first()->name}\" has no code. Give it one (such as DE) under Programmes first: it becomes part of every enrolment ID.");
        }

        return $found->first();
    }

    private function date(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }
        // Excel rewrites dates as 5/26/2025; day and month cannot be told apart, so refuse them.
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new RuntimeException("The date \"{$value}\" must be written as YYYY-MM-DD.");
        }

        return Carbon::parse($value);
    }

    private function dateTime(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }
        $day = $this->date(substr($value, 0, 10));
        if (strlen($value) > 10 && ! preg_match('/^ ([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', substr($value, 10))) {
            throw new RuntimeException("The time \"{$value}\" must be written as YYYY-MM-DD HH:MM:SS.");
        }

        return strlen($value) > 10 ? Carbon::parse($value) : $day;
    }

    private function entry(string $file, string $record, string $message): array
    {
        return compact('file', 'record', 'message');
    }

    /** @return array<string, list<array<string, string>>> */
    private function read(string $folder): array
    {
        $all = [];
        foreach (self::FILES as $file => $required) {
            $path = rtrim($folder, '/\\').DIRECTORY_SEPARATOR.$file;
            if (! is_file($path) || ! ($handle = fopen($path, 'r'))) {
                throw new RuntimeException("The file {$file} is missing from {$folder}.");
            }
            $header = array_map('trim', fgetcsv($handle, null, ',', '"', '') ?: []);
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            if ($missing = array_diff($required, $header)) {
                throw new RuntimeException("{$file} has no column: ".implode(', ', $missing).'.');
            }
            $all[$file] = [];
            $line = 1;
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw new RuntimeException("{$file}, row {$line}: it has ".count($values).' columns instead of '.count($header).'.');
                }
                $all[$file][] = array_map('trim', array_combine($header, $values));
            }
            fclose($handle);
        }

        return $all;
    }
}
