<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\MigrationStagingRecord;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LegacyLearningImportTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;
    private array $files;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Programme::create(['name' => 'Digital Empowerment', 'code' => 'DE', 'status' => 'active']);
        Branch::create(['name' => 'Kampala', 'code' => 'KLA']);
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'legacy_'.uniqid();
        File::makeDirectory($this->folder);
        $person = fn ($id, $no, $email) => ['old_unique_id' => $id, 'student_no' => $no, 'given_name' => 'Amina', 'surname' => 'Nakato', 'other_name' => '', 'email' => $email, 'email_was_verified' => '1', 'phone' => '+256772000001', 'gender' => '', 'date_of_birth' => '2001-04-05', 'country' => 'Uganda', 'is_pwd' => '0', 'old_branch_id' => '1', 'registered_at' => '2025-05-20 10:00:00'];
        $this->files = [
            '1_branches.csv' => [
                ['old_branch_id' => '1', 'old_name' => 'WITU-Kampala', 'location' => 'Kampala', 'match_existing_branch' => 'Kampala', 'suggested_code' => 'KLA'],
                ['old_branch_id' => '3', 'old_name' => 'era92', 'location' => 'Rubaga', 'match_existing_branch' => '', 'suggested_code' => 'ERA92'],
            ],
            '2_courses.csv' => [
                ['old_course_id' => '1', 'title' => 'BASIC COMPUTING', 'old_code' => 'COO1', 'old_status' => 'active'],
                ['old_course_id' => '7', 'title' => 'SOFT SKILLS', 'old_code' => 'COO7', 'old_status' => 'inactive'],
            ],
            '3_cohorts.csv' => [['old_intake_id' => '7', 'name' => 'May 2025 - WITU-Kampala', 'old_branch_id' => '1', 'start_date' => '2025-05-26', 'end_date' => '2025-09-30']],
            '4_participants.csv' => [$person('aa1', '25/DE/11111', 'amina@example.org'), $person('bb2', '01', 'other@example.org')],
            '5_enrolments.csv' => [
                ['old_registration_id' => '10', 'old_unique_id' => 'aa1', 'old_course_id' => '1', 'old_intake_id' => '7', 'status' => 'completed', 'enrolled_at' => '2025-05-27 09:00:00', 'completed_on' => '2026-07-10'],
                ['old_registration_id' => '11', 'old_unique_id' => 'aa1', 'old_course_id' => '7', 'old_intake_id' => '7', 'status' => 'enrolled', 'enrolled_at' => '2025-05-27 09:00:00', 'completed_on' => ''],
            ],
            '6_certificates.csv' => [['certificate_no' => 'CERT-2026-000001', 'old_unique_id' => 'aa1', 'old_course_id' => '1', 'old_intake_id' => '7', 'name_on_certificate' => 'Nakato Amina Grace', 'completed_on' => '2026-07-10', 'issued_at' => '2026-07-10 12:00:00']],
        ];
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function import(bool $commit = true): int
    {
        foreach ($this->files as $name => $rows) {
            $handle = fopen($this->folder.DIRECTORY_SEPARATOR.$name, 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ',', '"', '');
            }
            fclose($handle);
        }

        return $this->withoutMockingConsoleOutput()->artisan('legacy:import-learning', ['folder' => $this->folder] + ($commit ? ['--commit' => true] : []));
    }

    public function test_a_trial_run_changes_nothing(): void
    {
        $this->assertSame(0, $this->import(false));
        $this->assertSame([0, 1, 0, 0, 0], [User::count(), Branch::count(), Course::count(), MigrationStagingRecord::count(), DB::table('enrolment_identity_sequences')->count()]);
    }

    public function test_it_brings_everything_over_without_telling_anyone(): void
    {
        $this->assertSame(0, $this->import());

        $user = User::where('email', 'amina@example.org')->firstOrFail();
        $this->assertSame(['25/DE/11111', 'pending', 'participant'], [$user->participant_code, $user->status, $user->user_type]);
        $this->assertSame('2025-05-20', $user->created_at->toDateString());
        $this->assertSame('Kampala', $user->profile->branch->name);
        $this->assertNull($user->profile->gender);
        $this->assertStringStartsWith('EH25-', User::where('email', 'other@example.org')->value('participant_code'));

        $done = Enrolment::where('user_id', $user->id)->where('status', 'completed')->firstOrFail();
        $this->assertStringStartsWith('DE/KLA/C'.$done->cohort_id.'/25/', $done->enrolment_code);
        $this->assertSame('100.00', $done->progress_percent);
        $this->assertSame(['draft', 'archived'], Course::orderBy('id')->pluck('status')->all());

        $certificate = Certificate::firstOrFail();
        $this->assertSame(['CERT-2026-000001', 'Nakato Amina Grace', '2026-07-10'], [$certificate->certificate_number, $certificate->recipient_name, $certificate->issued_on->toDateString()]);
        $this->get(route('certificates.verify', $certificate->verification_token))->assertOk()->assertSee('Nakato Amina Grace');

        $this->assertSame(0, DB::table('user_notifications')->count());
        Mail::assertNothingOutgoing();
        $this->assertSame(10, MigrationStagingRecord::count());
    }

    public function test_running_again_adds_nothing_even_after_an_email_change(): void
    {
        $this->import();
        User::where('email', 'amina@example.org')->update(['email' => 'new@example.org']);
        $this->assertSame(0, $this->import());
        $this->assertSame([2, 2, 2, 2, 1, 10], [User::count(), Branch::count(), Course::count(), Enrolment::count(), Certificate::count(), MigrationStagingRecord::count()]);
    }

    public function test_someone_already_here_keeps_their_details_and_id(): void
    {
        $user = User::factory()->create(['name' => 'Amina N', 'email' => 'Amina@example.org', 'phone' => '0700', 'user_type' => 'participant', 'status' => 'active']);
        $user->profile()->create(['gender' => 'female', 'country' => 'Kenya']);
        $code = $user->fresh()->participant_code;

        $this->assertSame(0, $this->import());

        $user->refresh();
        $this->assertSame(['Amina N', '0700', 'active', $code], [$user->name, $user->phone, $user->status, $user->participant_code]);
        $this->assertSame(['female', 'Kenya', 'Nakato'], [$user->profile->gender, $user->profile->country, $user->profile->surname]);
        $this->assertSame(['25/DE/11111'], $user->participantIdAliases()->pluck('alias')->all());
        $this->assertSame(2, $user->enrolments()->count());
    }

    public function test_one_bad_row_stops_the_whole_import(): void
    {
        $this->files['5_enrolments.csv'][1]['old_unique_id'] = 'missing';
        $this->assertSame(1, $this->import());
        $this->assertSame([0, 0, 0], [User::count(), Enrolment::count(), Certificate::count()]);
    }

    public function test_dates_rewritten_by_excel_are_refused(): void
    {
        $this->files['3_cohorts.csv'][0]['start_date'] = '5/26/2025';
        $this->assertSame(1, $this->import());
        $this->assertSame(0, User::count());
    }
}
