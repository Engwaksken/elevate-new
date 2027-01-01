<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceAdvisory;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIdentity;
use App\Models\AttendanceImport;
use App\Models\AttendancePunch;
use App\Models\AttendanceReport;
use App\Models\AttendanceSchedule;
use App\Models\AttendanceScheduleAssignment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\StaffExit;
use App\Models\User;
use App\Services\Attendance\AdvisoryService;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceImporter;
use App\Services\Attendance\AttendanceReports;
use App\Services\Attendance\AttendanceSettings;
use App\Services\LeaveSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Attendance from the clock file to the message. June 2026: Monday 1 June to Sunday 7 June is the week used. */
class StaffAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;
    private User $it;
    private Employee $ann;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo('2026-07-15 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        [$this->hr, $this->it] = [$this->person('hr'), $this->person('it-lead')];
        $this->ann = $this->employee('Ann Example', '1001');
    }

    private function person(?string $role = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function employee(string $name, ?string $number = null, array $attributes = []): Employee
    {
        $employee = Employee::create($attributes + ['user_id' => $this->person(null, ['name' => $name])->id, 'employee_number' => 'E'.fake()->unique()->numberBetween(100, 99999), 'status' => 'active', 'start_date' => '2025-01-01']);
        if ($number) {
            AttendanceIdentity::create(['device_user_id' => $number, 'employee_id' => $employee->id]);
        }

        return $employee;
    }

    private function csv(array $rows, string $header = 'Person ID,Name,Date Time,Event'): string
    {
        return $header."\n".implode("\n", $rows)."\n";
    }

    /** Clock in and out for each day given. */
    private function rows(string $number, array $dates, string $in = '08:00', string $out = '17:00'): array
    {
        return array_merge(...array_map(fn ($d) => ["$number,Someone,$d $in:00,In", "$number,Someone,$d $out:00,Out"], $dates));
    }

    private function dates(string $from, int $days): array
    {
        return array_map(fn ($i) => CarbonImmutable::parse($from)->addDays($i)->toDateString(), range(0, $days - 1));
    }

    private function upload(string $content, string $name = 'clock.csv'): AttendanceImport
    {
        $this->actingAs($this->it)->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent($name, $content)])->assertSessionHasNoErrors();

        return AttendanceImport::latest('id')->first();
    }

    private function preview(string $content, array $mapping = ['device_user_id' => 0, 'person_name' => 1, 'datetime' => 2, 'event' => 3], string $format = 'Y-m-d'): AttendanceImport
    {
        $import = $this->upload($content);
        $this->post(route('admin.hr.attendance.imports.preview', $import), ['mapping' => $mapping, 'date_format' => $format, 'timezone' => config('app.timezone')])->assertSessionHasNoErrors();

        return $import->fresh();
    }

    private function import(array $rows): AttendanceImport
    {
        $import = $this->preview($this->csv($rows));
        $this->post(route('admin.hr.attendance.imports.commit', $import))->assertSessionHasNoErrors();

        return $import->fresh();
    }

    private function day(string $date, ?Employee $employee = null): array
    {
        $d = CarbonImmutable::parse($date);

        return app(AttendanceCalculator::class)->days(Employee::whereKey(($employee ?? $this->ann)->id)->get(), $d, $d)[($employee ?? $this->ann)->id][$date];
    }

    private function confirmRules(array $extra = []): void
    {
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.settings.rules'), $extra + ['target' => '80', 'week_starts' => 1, 'pairing' => 'first_last', 'fieldwork' => 'exclude', 'repeat_minutes' => 2, 'confirm' => 1])->assertSessionHasNoErrors();
    }

    private function correct(string $date, string $kind, array $extra = []): void
    {
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.person.adjust', $this->ann), $extra + ['date' => $date, 'kind' => $kind, 'reason' => 'Checked with the supervisor'])->assertSessionHasNoErrors();
    }

    private function prepare(string $type = 'weekly', string $date = '2026-06-03', array $extra = []): AttendanceReport
    {
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.reports.prepare'), $extra + ['type' => $type, 'date' => $date])->assertSessionHasNoErrors();

        return AttendanceReport::latest('id')->first();
    }

    private function line(AttendanceReport $report, ?Employee $employee = null)
    {
        return $report->lines()->where('employee_id', ($employee ?? $this->ann)->id)->firstOrFail();
    }

    /** A verified and released week in which Ann attended three of five days. */
    private function belowWeek(): AttendanceReport
    {
        $this->confirmRules();
        $this->import($this->rows('1001', $this->dates('2026-06-01', 3)));
        $this->correct('2026-06-04', 'absent');
        $this->correct('2026-06-05', 'absent');

        return $this->prepare();
    }

    private function verifyAndRelease(AttendanceReport $report): AttendanceReport
    {
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.reports.release', $report))->assertSessionHasNoErrors();

        return $report->fresh();
    }

    public function test_a_file_is_checked_before_anything_is_imported(): void
    {
        $import = $this->preview($this->csv(['1001,Ann,2026-06-01 08:02:00,In', '1001,Ann,2026-06-01 08:02:00,In', '1001,Ann,2026-13-45 08:00:00,In', ',Ann,2026-06-01 09:00:00,In', '9999,Stranger,2026-06-01 08:00:00,In', '1001,Ann,2026-06-01 17:00:00,Lunch', '1001,Ann,2027-06-01 17:00:00,Out']));

        $this->assertSame([7, 2, 1, 4, 1], [$import->rows_total, $import->rows_accepted, $import->rows_duplicate, $import->rows_rejected, $import->rows_unmatched]);
        $this->assertSame(['Y-m-d'], app(AttendanceImporter::class)->outline($import)['formats']);
        $this->assertSame(0, AttendancePunch::count());
        $this->get(route('admin.hr.attendance.imports.show', $import))->assertOk()->assertSee('is not a valid date and time')->assertSee('No person number')->assertSee('Not matched yet');
        $this->post(route('admin.hr.attendance.imports.commit', $import))->assertRedirect(route('admin.hr.attendance.imports.show', $import));
        $this->assertSame(2, AttendancePunch::count());
        $this->assertSame([], Storage::disk('local')->allFiles('attendance'));
        $this->post(route('admin.hr.attendance.imports.commit', $import))->assertSessionHasErrors('import');
        $this->assertSame(2, AttendancePunch::count());
    }

    public function test_importing_the_same_times_again_adds_nothing(): void
    {
        $rows = $this->rows('1001', $this->dates('2026-06-01', 2));
        $this->import($rows);
        $this->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('again.csv', $this->csv($rows))])->assertSessionHasErrors('file');

        $second = $this->import([...$rows, ...$this->rows('1001', ['2026-06-03'])]);
        $this->assertSame([2, 4], [$second->rows_accepted, $second->rows_duplicate]);
        $this->assertSame(6, AttendancePunch::count());
        $this->assertSame(480, $this->day('2026-06-01')['worked']);
    }

    public function test_two_files_checked_at_the_same_time_do_not_double_the_times(): void
    {
        $a = $this->preview($this->csv($this->rows('1001', ['2026-06-01'])));
        $b = $this->preview($this->csv([...$this->rows('1001', ['2026-06-01']), ...$this->rows('1001', ['2026-06-02'])]));
        $this->post(route('admin.hr.attendance.imports.commit', $a));
        $this->post(route('admin.hr.attendance.imports.commit', $b))->assertSessionHasNoErrors();
        $this->assertSame(4, AttendancePunch::count());
    }

    public function test_other_file_layouts_are_read(): void
    {
        // Title row, semicolons, day/month dates, one row per day, a night shift, and a fingerprint column that must not be kept.
        $text = "Attendance export;;;;\nEmployee ID;Date;Clock In;Clock Out;Fingerprint\n1001;01/06/2026;8:05 AM;5:10 PM;SECRETTEMPLATE\n1001;02/06/2026;22:00;06:00;SECRETTEMPLATE\n";
        $import = $this->upload(mb_convert_encoding("\u{FEFF}".$text, 'UTF-16LE', 'UTF-8'));
        $outline = app(AttendanceImporter::class)->outline($import);
        $this->assertSame(['device_user_id' => 0, 'date' => 1, 'clock_in' => 2, 'clock_out' => 3], $outline['suggested']);
        $this->assertContains('d/m/Y', $outline['formats']);
        $this->assertContains('m/d/Y', $outline['formats']);
        $this->get(route('admin.hr.attendance.imports.show', $import))->assertOk()->assertSee('can be read in more than one way')->assertDontSee('SECRETTEMPLATE');

        $this->post(route('admin.hr.attendance.imports.preview', $import), ['mapping' => $outline['suggested'], 'date_format' => 'd/m/Y', 'timezone' => config('app.timezone')])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.imports.commit', $import))->assertSessionHasNoErrors();
        $this->assertSame(['2026-06-01 08:05:00', '2026-06-01 17:10:00', '2026-06-02 22:00:00', '2026-06-03 06:00:00'], AttendancePunch::orderBy('punched_at')->get()->map(fn ($p) => $p->punched_at->format('Y-m-d H:i:s'))->all());
        $this->assertStringNotContainsString('SECRETTEMPLATE', json_encode($import->fresh()->rows()->get()).json_encode($import->fresh()->mapping));
    }

    public function test_a_timecard_report_is_read(): void
    {
        // Days 1 and 2 of June fit two date formats; the weekday settles it. Rows without a date belong to the day above.
        $import = $this->upload(implode("\r\n", [
            ',,,,Timecard Report,,', 'Pay Period,,,06/01/2026-06/30/2026,,,', 'Employee,,,Ann Example (1001),,,', 'Date,,IN,OUT,Work Time, Daily Total, Note',
            'MON,06/01/2026,8:05 am,5:10 pm,9.08,9.08,', 'TUE,06/02/2026,12:02 pm,,,,Missing OUT', ',,,6:43 pm,,,Missing IN', 'WED,06/03/2026,,,,,', 'Total Hours,,,,,9.08,', ',,,,,,',
            'Employee,,,Bea Example (7),,,', 'Date,,IN,OUT,Work Time, Daily Total, Note', 'MON,06/01/2026,8:00 am,nonsense,,,', 'Total Hours,,,,,0,', '',
        ]));
        // It says by itself what everything is, so it is imported straight away.
        $this->assertSame('imported', $import->status);
        $this->assertSame([5 => 'ready', 6 => 'ready', 7 => 'ready', 13 => 'rejected'], $import->rows()->orderBy('row_number')->pluck('status', 'row_number')->all());
        $this->assertSame(['2026-06-01 08:05:00 in', '2026-06-01 17:10:00 out', '2026-06-02 12:02:00 in', '2026-06-02 18:43:00 out'],
            AttendancePunch::orderBy('punched_at')->get()->map(fn ($p) => $p->punched_at->format('Y-m-d H:i:s').' '.$p->direction)->all());
        $this->assertSame(['12:02', '18:43'], [$this->day('2026-06-02')['in'], $this->day('2026-06-02')['out']]);
    }

    private function timecard(string $person, array $days): string
    {
        return implode("\r\n", [',,,,Timecard Report,,', "Employee,,,$person,,,", 'Date,,IN,OUT,Work Time, Daily Total, Note', ...$days, '']);
    }

    public function test_an_uploaded_timecard_shows_who_clocked_in(): void
    {
        $file = $this->timecard('Zed Unknown (55)', ['MON,06/15/2026,8:00 am,4:30 pm,,,', 'TUE,06/16/2026,8:10 am,,,,']).$this->timecard('Ann In File (1001)', ['MON,06/15/2026,9:00 pm,5:00 am,,,']);
        $this->actingAs($this->hr)->followingRedirects()->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertOk()
            ->assertSee('1 of 2 people on the device are not matched to a staff member yet')
            ->assertSeeInOrder(['<td>1</td><td><strong>Ann Example', '<td>2</td><td><strong>Zed Unknown'], false)
            ->assertSeeInOrder(['15 Jun to 19 Jun', 'Part of the week', '21:00', '05:00', 'Absent', '08:00', '16:30', '08:10', 'No clock-out']);
        $this->followRedirects = false;
        $import = AttendanceImport::sole();
        $this->get(route('admin.hr.attendance.imports.show', ['import' => $import, 'rows' => 'all']))->assertOk()->assertSee('Weekly attendance in this file');
        $this->assertStringContainsString('Zed Unknown', $this->get(route('admin.hr.attendance.imports.show', ['import' => $import, 'export' => 'csv']))->streamedContent());
        $this->get(route('admin.hr.attendance.index'))->assertOk()->assertSee('View staff attendance');
        $this->actingAs($this->person())->get(route('admin.hr.attendance.imports.show', $import))->assertForbidden();
    }

    public function test_weeks_show_days_attended_of_five_and_a_percentage(): void
    {
        $bea = $this->employee('Bea Mary Sample');
        \App\Models\LeaveRequest::create(['employee_id' => $this->ann->id, 'leave_type_id' => \App\Models\LeaveType::create(['name' => 'Annual', 'code' => 'AN', 'days_allowed' => 20, 'is_active' => true])->id, 'start_date' => '2026-06-18', 'end_date' => '2026-06-19', 'days_requested' => 2, 'status' => 'hr_approved']);
        $row = fn ($d, $out = '5:00 pm') => strtoupper(CarbonImmutable::parse("2026-06-$d")->format('D')).",06/$d/2026,8:00 am,$out,,,";
        // Ann: week 1 four days of five, one without a clock-out, and a Saturday; week 2 three days and two of leave.
        $file = $this->timecard('Ann Example (1001)', [$row('08'), $row('09'), $row('10'), $row('11', ''), $row('13'), $row('15'), $row('16'), $row('17')])
            .$this->timecard('Sample Bea (7)', array_map($row, ['08', '09', '10', '11', '12', '15', '19', '22']));
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertSessionHasNoErrors();
        // Matched by the name on the device, without anybody choosing.
        $this->assertSame($bea->id, AttendanceIdentity::where('device_user_id', '7')->sole()->employee_id);

        $holidays = app(\App\Services\Attendance\AttendanceSettings::class)->holidays();
        $this->assertArrayNotHasKey('2026-06-08', $holidays);
        $page = $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-06']))->assertOk();
        $figures = $page->viewData('people')->mapWithKeys(fn ($p) => [$p['name'] => array_map(fn ($w) => [$w['attended'], $w['counted'], $w['percent']], array_values($p['weeks']))])->all();
        $open = 5 - count(array_intersect_key($holidays, array_flip($this->dates('2026-06-08', 5))));
        $ann = $open === 5 ? 4 : 3;
        $this->assertSame([[$ann, $open, (int) round($ann * 100 / $open)], [3, 3, 100], [0, 1, 0]], $figures['Ann Example']);
        $this->assertSame([[$open, $open, 100], [2, 5, 40], [1, 1, 100]], $figures['Bea Mary Sample']);
        $page->assertSee('2 of 5 days')->assertSee('40%')->assertSee('Everyone')->assertSee('Also clocked at the weekend: Sat 13 Jun')->assertSee('Leave');

        $this->assertStringContainsString('40%', $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-06', 'export' => 'csv']))->streamedContent());
        $this->get(route('admin.hr.attendance.weekly'))->assertOk()->assertSee('June 2026');
        $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-01']))->assertOk()->assertSee('Nobody clocked in this period');
        $this->actingAs($this->person())->get(route('admin.hr.attendance.weekly'))->assertForbidden();
    }

    public function test_the_summary_adds_up_the_weeks_for_charts(): void
    {
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.summary'))->assertOk()->assertSee('Nobody clocked in this period');
        \App\Models\LeaveRequest::create(['employee_id' => $this->ann->id, 'leave_type_id' => \App\Models\LeaveType::create(['name' => 'Annual', 'code' => 'AN', 'days_allowed' => 20, 'is_active' => true])->id, 'start_date' => '2026-06-19', 'end_date' => '2026-06-19', 'days_requested' => 1, 'status' => 'hr_approved']);
        $file = $this->timecard('Ann Example (1001)', ['MON,06/15/2026,8:00 am,5:00 pm,,,', 'TUE,06/16/2026,8:10 am,,,,'])
            .$this->timecard('Zed Unknown (55)', ['MON,06/15/2026,8:00 am,5:00 pm,,,', 'FRI,06/19/2026,8:00 am,5:00 pm,,,']);
        $this->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertSessionHasNoErrors();

        $page = $this->get(route('admin.hr.attendance.summary'))->assertOk()->assertSee('June 2026')->assertSee('What happened to the working days')->assertSeeInOrder(['Ann Example', 'Zed Unknown']);
        $summary = $page->viewData('summary');
        // Ann: a full day, a day without clock-out, two absent, one on leave. Zed: two full days, three absent.
        $this->assertSame(['complete' => 3, 'short' => 0, 'missing' => 1, 'absent' => 5, 'leave' => 1], $summary['parts']);
        $this->assertSame([100, 50, 0, 0, 100], array_column($summary['weekdays'], 'percent'));
        $this->assertSame([50, 40], $summary['people']->pluck('percent')->all());
        $this->assertSame([4, 9], [$page->viewData('total')['attended'], $page->viewData('total')['counted']]);
        $this->assertSame(4, substr_count($page->getContent(), '<path d="M100 100L'));

        $this->get(route('admin.hr.attendance.summary', ['month' => '2026-07', 'months' => 3]))->assertOk()->assertSee('May 2026 to July 2026')->assertSee('Zed Unknown');
        $this->get(route('admin.hr.attendance.summary', ['months' => 50]))->assertSessionHasErrors('months');
        $this->assertStringContainsString('Zed Unknown', $this->get(route('admin.hr.attendance.summary', ['export' => 'csv']))->streamedContent());
        $this->actingAs($this->person())->get(route('admin.hr.attendance.summary'))->assertForbidden();
    }

    public function test_long_days_and_evening_presses_recorded_as_clock_ins(): void
    {
        $line = fn ($at, $way) => "1001,Ann,2026-06-$at,$way";
        $this->import([
            $line('15 06:00:00', 'In'), $line('15 23:00:00', 'Out'),
            $line('16 06:05:00', 'In'), $line('17 00:40:00', 'Out'), // left after midnight
            $line('17 06:10:00', 'In'), $line('17 22:50:00', 'In'), // leaving recorded as a clock-in
            $line('18 17:05:00', 'In'), $line('18 17:20:00', 'In'), // only pressed when leaving
            $line('19 08:00:00', 'In'), $line('19 08:20:00', 'In'), // pressed twice in the morning, never when leaving
        ]);
        $day = fn ($d) => array_slice(array_intersect_key($this->day("2026-06-$d"), array_flip(['status', 'in', 'out', 'worked'])), 0);
        $this->assertSame(['status' => 'attended', 'in' => '06:00', 'out' => '23:00', 'worked' => 960], $day(15));
        $this->assertSame(['status' => 'attended', 'in' => '06:05', 'out' => '00:40', 'worked' => 1055], $day(16));
        $this->assertSame(['status' => 'attended', 'in' => '06:10', 'out' => '22:50', 'worked' => 940], $day(17));
        $this->assertSame(['status' => 'missing_punch', 'in' => null, 'out' => '17:20', 'worked' => 0], $day(18));
        $this->assertSame(['status' => 'missing_punch', 'in' => '08:00', 'out' => null, 'worked' => 0], $day(19));
        $this->assertStringContainsString('read as leaving', $this->day('2026-06-17')['note']);
        $this->assertNull($this->day('2026-06-15')['note']);

        // The weekly page reads the same file the same way.
        $ann = $this->actingAs($this->hr)->get(route('admin.hr.attendance.weekly', ['month' => '2026-06']))->assertOk()->viewData('people')->sole();
        $this->assertSame([['06:00', '23:00', 1020], ['06:05', '00:40', 1115], ['06:10', '22:50', 1000], [null, '17:20', 0], ['08:00', null, 0]], array_map('array_values', array_values($ann['days'])));
    }

    public function test_staff_on_leave_are_listed_without_clocking_in(): void
    {
        $type = \App\Models\LeaveType::create(['name' => 'Annual', 'code' => 'AN', 'days_allowed' => 20, 'is_active' => true]);
        $leave = fn ($employee, $from, $to, $status = 'hr_approved') => \App\Models\LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => $from, 'end_date' => $to, 'days_requested' => 5, 'status' => $status]);
        $leave($this->ann, '2026-06-18', '2026-06-19');
        $leave($bea = $this->employee('Bea Away'), '2026-06-15', '2026-06-19');
        $leave($this->employee('Cat Waiting'), '2026-06-15', '2026-06-19', 'pending');
        $leave($this->employee('Dan Later'), '2026-06-22', '2026-06-26'); // no clock file for that week
        $leave(tap($this->employee('Eve Left'))->update(['status' => 'exited']), '2026-06-15', '2026-06-19');
        $file = $this->timecard('Ann Example (1001)', ['MON,06/15/2026,8:00 am,4:30 pm,,,', 'FRI,06/19/2026,8:00 am,4:30 pm,,,']);
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertSessionHasNoErrors();

        $people = $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-06']))->assertOk()->assertSee('2 on leave')->assertSee('<strong>On leave</strong><small>5 days</small>', false)->viewData('people');
        $this->assertStringContainsString('On leave', $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-06', 'export' => 'csv']))->streamedContent());
        $this->assertSame([['Ann Example', 1, 3, 2, 33], ['Bea Away', 0, 0, 5, null]], $people->map(fn ($p) => [$p['name'], $p['total']['attended'], $p['total']['counted'], $p['total']['leave'], $p['total']['percent']])->all());
        $summary = $this->get(route('admin.hr.attendance.summary', ['month' => '2026-06']))->assertOk()->assertSee('<strong>On leave</strong>', false)->viewData('summary');
        $this->assertSame([7, ['Ann Example', 'Bea Away'], 1], [$summary['parts']['leave'], $summary['people']->pluck('name')->all(), $summary['below']]);
        // The page of one clock file keeps to the people in it.
        $this->assertSame(['Ann Example'], $this->get(route('admin.hr.attendance.imports.show', AttendanceImport::sole()))->assertOk()->viewData('people')->pluck('name')->all());
    }

    public function test_full_time_hours_are_eight_to_five_and_part_time_staff_are_not_held_to_them(): void
    {
        $pat = $this->employee('Pat Half');
        $pat->update(['employment_type' => 'Part-time']);
        $this->ann->update(['employment_type' => 'Full-time']);
        $file = $this->timecard('Ann Example (1001)', ['MON,06/15/2026,8:00 am,5:00 pm,,,', 'TUE,06/16/2026,8:15 am,5:00 pm,,,', 'WED,06/17/2026,8:16 am,5:00 pm,,,']).$this->timecard('Pat Half (7)', ['MON,06/15/2026,9:00 am,1:00 pm,,,']);
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertSessionHasNoErrors();
        $this->assertSame(['attended', 480, 0], [$this->day('2026-06-15')['status'], $this->day('2026-06-15')['worked'], $this->day('2026-06-15')['late']]);
        // Fifteen minutes late is allowed, sixteen is not.
        $this->assertSame(['attended', 465, 0], [$this->day('2026-06-16')['status'], $this->day('2026-06-16')['worked'], $this->day('2026-06-16')['late']]);
        $this->assertSame(['short', 464, 16], [$this->day('2026-06-17')['status'], $this->day('2026-06-17')['worked'], $this->day('2026-06-17')['late']]);
        $date = CarbonImmutable::parse('2026-06-15');
        $half = app(\App\Services\Attendance\AttendanceCalculator::class)->days(Employee::whereKey($pat->id)->get(), $date, $date)[$pat->id]['2026-06-15'];
        $this->assertSame(['attended', 0, 0], [$half['status'], $half['late'], $half['early']]);
        $totals = fn () => $this->get(route('admin.hr.attendance.weekly', ['month' => '2026-06']))->assertOk()->viewData('people')->mapWithKeys(fn ($p) => [$p['name'] => [$p['total']['short'], $p['total']['extra']]])->all();
        $this->assertSame(['Ann Example' => [1, 0], 'Pat Half' => [0, 0]], $totals());
        $this->get(route('admin.hr.attendance.settings'))->assertOk()->assertSee('Part-time staff without their own hours: Pat Half');

        // HR can allow more or less.
        $this->get(route('admin.hr.attendance.settings'))->assertSee('Up to 15 minutes late or early is allowed');
        $this->post(route('admin.hr.attendance.settings.schedule'), ['name' => 'Full time', 'on' => range(1, 5), 'start' => array_fill_keys(range(1, 5), '08:00'), 'end' => array_fill_keys(range(1, 5), '17:00'), 'grace_minutes' => 20, 'break_minutes' => 60, 'daily_hours' => 8, 'is_default' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['attended', 0], [$this->day('2026-06-17')['status'], $this->day('2026-06-17')['late']]);
        $this->assertSame([0, 0], $totals()['Ann Example']);
    }

    public function test_staff_can_be_searched_on_the_attendance_pages(): void
    {
        $bea = $this->employee('Bea Mary Sample');
        $bea->update(['employee_number' => 'W-777']);
        $file = $this->timecard('Ann Example (1001)', ['MON,06/15/2026,8:00 am,4:30 pm,,,']).$this->timecard('Sample Bea (7)', ['MON,06/15/2026,8:00 am,4:30 pm,,,', 'TUE,06/16/2026,8:00 am,4:30 pm,,,']);
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent('june.csv', $file)])->assertSessionHasNoErrors();
        $find = fn ($route, $search, $more = []) => $this->get(route('admin.hr.attendance.'.$route, ['search' => $search, 'month' => '2026-06'] + $more))->assertOk()->viewData($route === 'summary' ? 'summary' : 'people');
        $names = fn (...$a) => collect($a[0] === 'summary' ? $find(...$a)['people'] : $find(...$a))->pluck('name')->all();
        foreach (['weekly', 'summary'] as $page) {
            $this->assertSame(['Bea Mary Sample'], $names($page, 'sample bea'));
            $this->assertSame(['Bea Mary Sample'], $names($page, 'W-777'));
            $this->assertSame([], $names($page, 'nobody'));
            $this->assertCount(2, $names($page, ''));
            $this->get(route('admin.hr.attendance.'.$page, ['search' => ['x']]))->assertSessionHasErrors('search');
        }
        $this->assertSame(['Ann Example'], $names('imports.show', 'ann', ['import' => AttendanceImport::sole()]));
        $found = $this->get(route('admin.hr.attendance.weekly', ['search' => 'bea', 'month' => '2026-06']))->assertSee('Staff found');
        $this->assertSame([2, 2], [$found->viewData('total')['attended'], $found->viewData('total')['counted']]);
        $this->assertStringNotContainsString('Ann Example', $this->get(route('admin.hr.attendance.weekly', ['search' => 'bea', 'month' => '2026-06', 'export' => 'csv']))->streamedContent());

        $this->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => '2026-06-15'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->get(route('admin.hr.attendance.index', ['search' => 'bea']))->assertOk()->viewData('reports')->sole()->lines_count);
        $this->assertSame(['Bea Mary Sample'], $this->get(route('admin.hr.attendance.reports.show', ['report' => \App\Models\AttendanceReport::sole(), 'search' => 'sample bea']))->assertOk()->viewData('lines')->pluck('name')->all());
        $this->get(route('admin.hr.attendance.index', ['search' => 'nobody']))->assertOk()->assertSee('No report with this staff member');

        foreach ([$this->ann, $bea] as $who) {
            \App\Models\AttendanceCorrection::create(['employee_id' => $who->id, 'status' => 'pending', 'date' => '2026-06-17', 'kind' => 'present', 'reason' => 'The device was off']);
        }
        $this->assertSame([$bea->id], $this->get(route('admin.hr.attendance.corrections', ['search' => 'sample bea']))->assertOk()->viewData('corrections')->pluck('employee_id')->all());
        $hours = AttendanceSchedule::create(['name' => 'Short', 'days' => [1 => ['start' => '09:00', 'end' => '13:00']]]);
        $this->post(route('admin.hr.attendance.settings.assign'), ['employee_ids' => [$this->ann->id, $bea->id], 'attendance_schedule_id' => $hours->id, 'starts_on' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->assertSame([$this->ann->id], $this->get(route('admin.hr.attendance.settings', ['search' => 'ann']))->assertOk()->viewData('assignments')->pluck('employee_id')->all());
    }

    public function test_everybody_works_eight_hours_and_more_is_extra(): void
    {
        $line = fn ($at, $way) => "1001,Ann,2026-06-$at,$way";
        $this->import([
            $line('15 06:00:00', 'In'), $line('15 23:00:00', 'Out'), $line('16 08:00:00', 'In'), $line('16 17:00:00', 'Out'),
            $line('17 08:00:00', 'In'), $line('17 16:44:00', 'Out'), $line('18 08:00:00', 'In'),
        ]);
        $this->assertSame(['attended', 'attended', 'short', 'missing_punch'], array_map(fn ($d) => $this->day("2026-06-$d")['status'], [15, 16, 17, 18]));
        $ann = $this->actingAs($this->hr)->get(route('admin.hr.attendance.weekly', ['month' => '2026-06']))->assertOk()->assertSee('1 under 8 hours')->assertSee('8:00 extra')->assertSee('0:16 too few')->viewData('people')->sole();
        $this->assertSame([4, 1, 480], [$ann['total']['attended'], $ann['total']['short'], $ann['total']['extra']]);
        $parts = $this->get(route('admin.hr.attendance.summary', ['month' => '2026-06']))->assertOk()->assertSee('Attended, under 8 hours')->viewData('summary')['parts'];
        $this->assertSame([2, 1, 1], [$parts['complete'], $parts['short'], $parts['missing']]);
        $this->actingAs($this->ann->user)->get(route('staff.attendance.index', ['month' => '2026-06']))->assertOk()->assertSee('8:00 above the daily hours')->assertSee('0:16 too few')->assertSee('Too few hours');
    }

    public function test_a_timecard_uploaded_earlier_is_imported_with_one_button(): void
    {
        $import = app(AttendanceImporter::class)->upload(UploadedFile::fake()->createWithContent('old.csv', $this->timecard('Ann (1001)', ['MON,06/15/2026,8:00 am,4:30 pm,,,'])), $this->hr);
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.index'))->assertOk()->assertSee('not imported yet');
        $this->get(route('admin.hr.attendance.imports.show', $import))->assertOk()->assertSee('Import now');
        $this->post(route('admin.hr.attendance.imports.now', $import))->assertRedirect(route('admin.hr.attendance.imports.show', $import));
        $this->assertSame(2, AttendancePunch::where('employee_id', $this->ann->id)->count());
    }

    public function test_files_that_are_not_csv_are_refused(): void
    {
        $this->actingAs($this->it);
        foreach (['clock.xlsx' => 'PK'.str_repeat('x', 50), 'clock.csv' => "PK\x03\x04\0\0binary\nmore", 'empty.csv' => ''] as $name => $content) {
            $this->post(route('admin.hr.attendance.imports.store'), ['file' => UploadedFile::fake()->createWithContent($name, $content)])->assertSessionHasErrors('file');
        }
        $this->assertSame(0, AttendanceImport::count());
        $import = $this->upload($this->csv(['1001,Ann,2026-06-01 08:00:00,In']));
        $this->post(route('admin.hr.attendance.imports.preview', $import), ['mapping' => ['person_name' => 1, 'datetime' => 2], 'date_format' => 'Y-m-d', 'timezone' => 'UTC'])->assertSessionHasErrors('mapping');
        $this->post(route('admin.hr.attendance.imports.preview', $import), ['mapping' => ['device_user_id' => 0], 'date_format' => 'Y-m-d', 'timezone' => 'UTC'])->assertSessionHasErrors('mapping');
    }

    public function test_error_exports_cannot_run_formulas(): void
    {
        $import = $this->preview($this->csv(['1001,"=HYPERLINK(""http://x"")",nonsense,In']));
        $csv = $this->get(route('admin.hr.attendance.imports.show', ['import' => $import, 'export' => 'csv', 'rows' => 'rejected']))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
    }

    public function test_numbers_are_matched_by_hand_and_past_times_follow(): void
    {
        $bea = $this->employee('Bea Example');
        $this->import($this->rows('2002', ['2026-06-01']));
        $this->assertSame(2, AttendancePunch::whereNull('employee_id')->count());
        $this->get(route('admin.hr.attendance.numbers'))->assertOk()->assertSee('2002');

        $this->post(route('admin.hr.attendance.numbers.match'), ['device_user_id' => '2002', 'employee_id' => $bea->id])->assertSessionHasNoErrors();
        $this->assertSame('attended', $this->day('2026-06-01', $bea)['status']);
        $this->post(route('admin.hr.attendance.numbers.match'), ['device_user_id' => '2002', 'employee_id' => $this->ann->id])->assertSessionHasErrors('device_user_id');

        // The number goes to somebody else from a date on.
        $identity = AttendanceIdentity::where('device_user_id', '2002')->first();
        $this->delete(route('admin.hr.attendance.numbers.unmatch', $identity), ['last_day' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.numbers.match'), ['device_user_id' => '2002', 'employee_id' => $this->ann->id, 'starts_on' => '2026-06-02'])->assertSessionHasNoErrors();
        $this->import($this->rows('2002', ['2026-06-02']));
        $this->assertSame('attended', $this->day('2026-06-02')['status']);
        $this->assertSame('no_record', $this->day('2026-06-02', $bea)['status']);
        $this->assertSame('attended', $this->day('2026-06-01', $bea)['status']);
    }

    public function test_numbers_are_suggested_by_name_and_matched_together(): void
    {
        $bea = $this->employee('Bea Mary Sample');
        $cat = $this->employee('Cat Sample');
        $this->employee('Dan Twin');
        $this->employee('Dan Twin');
        $line = fn ($number, $name) => "$number,$name,2026-06-01 08:00:00,In";
        // Names the other way round, an extra name, two people with one name, one word only, and somebody who already has a number.
        $this->import([$line(5, 'SAMPLE Bea'), $line(6, 'Sample Cat'), $line(7, 'Twin Dan'), $line(8, 'Sample'), $line(9, 'Example Ann')]);
        $page = $this->get(route('admin.hr.attendance.numbers'))->assertOk()->assertSee('2 of 5 filled in');
        $this->assertEquals([5 => $bea->id, 6 => $cat->id], $page->viewData('suggested'));

        $send = fn (array $people) => $this->post(route('admin.hr.attendance.numbers.match-all'), ['matches' => array_map(fn ($n, $id) => ['device_user_id' => (string) $n, 'employee_id' => $id], array_keys($people), $people)]);
        $send([5 => $bea->id, 6 => $bea->id])->assertSessionHasErrors();
        $send([5 => null])->assertSessionHasErrors('matches');
        $send([5 => $bea->id, 1001 => $cat->id])->assertSessionHasErrors('device_user_id');
        $this->assertSame(1, AttendanceIdentity::count());

        $send([5 => $bea->id, 6 => $cat->id, 7 => null])->assertSessionHasNoErrors();
        $this->assertSame([$bea->id, $cat->id], AttendancePunch::whereNotNull('employee_id')->orderBy('device_user_id')->pluck('employee_id')->all());
        $this->assertSame(3, AttendancePunch::whereNull('employee_id')->count());
        $this->actingAs($this->person())->post(route('admin.hr.attendance.numbers.match-all'), [])->assertForbidden();
    }

    public function test_each_kind_of_day_is_recognised(): void
    {
        app(LeaveSettings::class)->addHoliday('2026-06-03', 'Martyrs Day');
        $type = LeaveType::create(['name' => 'Annual', 'code' => 'AN', 'days_allowed' => 21, 'is_active' => true]);
        LeaveRequest::create(['employee_id' => $this->ann->id, 'leave_type_id' => $type->id, 'start_date' => '2026-06-04', 'end_date' => '2026-06-04', 'days_requested' => 1, 'reason' => 'Rest', 'status' => 'hr_approved']);
        LeaveRequest::create(['employee_id' => $this->ann->id, 'leave_type_id' => $type->id, 'start_date' => '2026-06-05', 'end_date' => '2026-06-05', 'days_requested' => 1, 'reason' => 'Rest', 'status' => 'pending']);
        $this->import(['1001,Ann,2026-06-01 08:20:00,In', '1001,Ann,2026-06-01 08:21:00,In', '1001,Ann,2026-06-01 16:30:00,Out', '1001,Ann,2026-06-02 08:00:00,In']);

        $monday = $this->day('2026-06-01');
        $this->assertSame(['short', 20, 30, 430], [$monday['status'], $monday['late'], $monday['early'], $monday['worked']]);
        $this->assertCount(2, $monday['times']);
        foreach (['2026-06-02' => 'missing_punch', '2026-06-03' => 'holiday', '2026-06-04' => 'leave', '2026-06-05' => 'no_record', '2026-06-06' => 'off'] as $date => $status) {
            $this->assertSame($status, $this->day($date)['status'], $date);
        }
        $this->assertSame('No clock-out.', $this->day('2026-06-02')['note']);
        $this->assertSame('future', $this->day('2026-07-16')['status']);

        $new = $this->employee('New Person', null, ['start_date' => '2026-06-03']);
        $this->assertSame('not_employed', $this->day('2026-06-02', $new)['status']);
        StaffExit::create(['employee_id' => $new->id, 'exit_type' => 'resignation', 'last_working_date' => '2026-06-10', 'status' => 'initiated']);
        $this->assertSame(['no_record', 'not_employed'], [$this->day('2026-06-10', $new)['status'], $this->day('2026-06-11', $new)['status']]);
    }

    public function test_night_and_flexible_shifts_and_least_hours(): void
    {
        $night = AttendanceSchedule::create(['name' => 'Night', 'days' => array_fill_keys(range(1, 5), ['start' => '22:00', 'end' => '06:00']), 'minimum_minutes' => 400]);
        AttendanceScheduleAssignment::create(['employee_id' => $this->ann->id, 'attendance_schedule_id' => $night->id, 'starts_on' => '2026-06-01']);
        $this->import(['1001,Ann,2026-06-01 21:55:00,In', '1001,Ann,2026-06-02 06:05:00,Out', '1001,Ann,2026-06-02 22:10:00,In', '1001,Ann,2026-06-03 01:00:00,Out']);
        $this->assertSame(['attended', 490, 0], [$this->day('2026-06-01')['status'], $this->day('2026-06-01')['worked'], $this->day('2026-06-01')['late']]);
        $this->assertSame(['short', 10], [$this->day('2026-06-02')['status'], $this->day('2026-06-02')['late']]);
        $this->assertSame('no_record', $this->day('2026-06-03')['status']);

        $night->update(['flexible' => true, 'minimum_minutes' => 0]);
        $this->assertSame(['attended', 0, 0], [$this->day('2026-06-02')['status'], $this->day('2026-06-02')['late'], $this->day('2026-06-02')['early']]);
    }

    public function test_every_in_and_out_can_be_counted_separately(): void
    {
        $this->import(['1001,A,2026-06-01 08:00:00,In', '1001,A,2026-06-01 12:00:00,Out', '1001,A,2026-06-01 14:00:00,In', '1001,A,2026-06-01 17:00:00,Out', '1001,A,2026-06-02 08:00:00,In', '1001,A,2026-06-02 12:00:00,Out', '1001,A,2026-06-02 14:00:00,In']);
        $this->assertSame(480, $this->day('2026-06-01')['worked']);
        $this->confirmRules(['pairing' => 'pairs']);
        $this->assertSame(420, $this->day('2026-06-01')['worked']);
        $this->assertSame('missing_punch', $this->day('2026-06-02')['status']);
    }

    public function test_the_target_is_compared_exactly(): void
    {
        $this->assertFalse(AttendanceCalculator::below(4, 5, 8000));
        $this->assertTrue(AttendanceCalculator::below(7999, 10000, 8000));
        $this->assertTrue(AttendanceCalculator::below(79999, 100000, 8000));
        $this->assertFalse(AttendanceCalculator::below(0, 0, 8000));
        $this->assertFalse(AttendanceCalculator::below(2, 3, 6666));
        $this->assertTrue(AttendanceCalculator::below(2, 3, 6667));
    }

    public function test_exactly_the_target_gets_no_message_and_undecided_days_neither(): void
    {
        $this->confirmRules();
        $bea = $this->employee('Bea Example', '1002');
        $this->import([...$this->rows('1001', $this->dates('2026-06-01', 4)), ...$this->rows('1002', $this->dates('2026-06-01', 2))]);
        $this->correct('2026-06-05', 'absent');
        $report = $this->prepare();
        $this->assertSame(['met', '80.00%'], [$this->line($report)->outcome, $this->line($report)->percentage()]);
        $this->assertSame(['provisional', 3], [$this->line($report, $bea)->outcome, $this->line($report, $bea)->unresolved_days]);
        $this->get(route('admin.hr.attendance.reports.show', $report))->assertOk()->assertSee('Not final');
        $this->verifyAndRelease($report);
        $this->assertSame(0, AttendanceAdvisory::count());
    }

    public function test_a_person_without_scheduled_days_is_not_applicable(): void
    {
        $this->confirmRules();
        foreach ($this->dates('2026-06-01', 5) as $date) {
            $this->correct($date, 'fieldwork');
        }
        $report = $this->prepare();
        $this->assertSame(['not_applicable', null, 5], [$this->line($report)->outcome, $this->line($report)->percentage(), $this->line($report)->approved_days]);
        $this->verifyAndRelease($report);
        $this->assertSame(0, AttendanceAdvisory::count());

        $this->confirmRules(['fieldwork' => 'credit']);
        $this->assertSame('met', $this->line($this->prepare('weekly', '2026-06-03', ['reason' => 'Rule changed']))->outcome);
    }

    public function test_a_month_is_counted_from_its_days_not_from_weeks(): void
    {
        $this->import($this->rows('1001', array_values(array_filter($this->dates('2026-06-01', 30), fn ($d) => CarbonImmutable::parse($d)->isWeekday() && $d <= '2026-06-19'))));
        foreach (array_filter($this->dates('2026-06-20', 11), fn ($d) => CarbonImmutable::parse($d)->isWeekday()) as $date) {
            $this->correct($date, 'absent');
        }
        $line = $this->line($this->prepare('monthly', '2026-06-10'));
        $this->assertSame([22, 15, 7, '68.18%', 'below'], [$line->scheduled_days, $line->attended_days, $line->absent_days, $line->percentage(), $line->outcome]);
        $this->assertCount(30, $line->days);
    }

    public function test_verifying_needs_confirmed_rules_a_finished_period_and_fresh_figures(): void
    {
        $this->import($this->rows('1001', $this->dates('2026-06-01', 3)));
        $report = $this->prepare();
        $this->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasErrors('report');
        $this->confirmRules();
        $this->post(route('admin.hr.attendance.reports.release', $report))->assertSessionHasErrors('report');
        $this->correct('2026-06-04', 'present');
        $this->get(route('admin.hr.attendance.reports.show', $report))->assertOk()->assertSee('Records changed after');
        $this->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasErrors('report');
        $report = $this->prepare();
        $this->assertSame(1, AttendanceReport::count());
        $this->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasErrors('report');
        $current = $this->prepare('weekly', '2026-07-15');
        $this->post(route('admin.hr.attendance.reports.verify', $current))->assertSessionHasErrors('report');
    }

    public function test_one_message_is_sent_on_release_and_a_new_version_replaces_it(): void
    {
        $report = $this->belowWeek();
        $this->post(route('admin.hr.attendance.reports.verify', $report))->assertSessionHasNoErrors();
        $advisory = AttendanceAdvisory::sole();
        $this->assertSame('draft', $advisory->status);
        $this->assertStringContainsString('60.00%', $advisory->body);
        Mail::assertNothingSent();
        $this->actingAs($this->ann->user)->get(route('staff.attendance.index'))->assertOk()->assertDontSee('Messages from HR');

        $this->actingAs($this->hr)->post(route('admin.hr.attendance.reports.release', $report))->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.reports.release', $report))->assertSessionHasErrors('report');
        $this->artisan('attendance:send-advisories')->assertSuccessful();
        Mail::assertSent(SystemMail::class, 1);
        Mail::assertSent(SystemMail::class, fn ($m) => ! str_contains($m->subjectLine, '%'));
        $this->assertSame(['sent', 1], [$advisory->fresh()->status, $advisory->fresh()->attempts]);
        $this->actingAs($this->ann->user)->get(route('staff.attendance.index'))->assertOk()->assertSee('Messages from HR')->assertSee('60.00%');
        $this->assertNotNull($advisory->fresh()->read_at);

        // A day turns out to have been worked: 4 of 5 is exactly 80%, so there is no second message.
        $this->correct('2026-06-04', 'present');
        $this->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => '2026-06-03'])->assertSessionHasErrors('reason');
        $second = $this->verifyAndRelease($this->prepare('weekly', '2026-06-03', ['reason' => 'Device fault confirmed']));
        $this->assertSame([2, 'released', 'superseded', 'withdrawn'], [$second->version, $second->status, $report->fresh()->status, $advisory->fresh()->status]);
        $this->assertSame(1, AttendanceAdvisory::count());
        $this->assertSame('below', $this->line($report)->outcome);

        // Below again in a third version: linked to the first message.
        $this->correct('2026-06-04', 'absent');
        $third = $this->verifyAndRelease($this->prepare('weekly', '2026-06-03', ['reason' => 'Correction was wrong']));
        $this->assertSame([$advisory->id, 'sent'], [$third->advisories()->sole()->previous_id, $third->advisories()->sole()->status]);
    }

    public function test_failed_deliveries_are_recorded_and_can_be_repeated(): void
    {
        $report = $this->belowWeek();
        $this->ann->user->forceFill(['email' => ''])->save();
        $this->verifyAndRelease($report);
        $advisory = AttendanceAdvisory::sole();
        $this->assertSame(['failed', true, false, 'No email address.'], [$advisory->status, $advisory->sent_in_app, $advisory->sent_email, $advisory->note]);
        $this->artisan('attendance:send-advisories');
        $this->artisan('attendance:send-advisories');
        $this->artisan('attendance:send-advisories');
        $this->assertSame(AdvisoryService::MAX_ATTEMPTS, $advisory->fresh()->attempts);

        $this->ann->user->forceFill(['email' => 'ann@example.test'])->save();
        $this->post(route('admin.hr.attendance.messages.update', $advisory), ['action' => 'retry'])->assertSessionHasNoErrors();
        $this->assertSame('sent', $advisory->fresh()->status);
        $this->assertSame(1, $this->ann->user->fresh()->hasMany(\App\Models\UserNotification::class)->where('title', 'like', 'About your attendance%')->count());
    }

    public function test_hr_can_change_or_hold_back_a_message(): void
    {
        $report = $this->belowWeek();
        $this->post(route('admin.hr.attendance.reports.verify', $report));
        $advisory = AttendanceAdvisory::sole();
        $this->post(route('admin.hr.attendance.messages.update', $advisory), ['action' => 'save', 'body' => 'Please come and see me.'])->assertSessionHasNoErrors();
        $this->assertSame('Please come and see me.', $advisory->fresh()->body);
        $this->post(route('admin.hr.attendance.messages.update', $advisory), ['action' => 'cancel'])->assertSessionHasErrors('reason');
        $this->post(route('admin.hr.attendance.messages.update', $advisory), ['action' => 'cancel', 'reason' => 'Spoke in person'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.reports.release', $report))->assertSessionHasNoErrors();
        Mail::assertNothingSent();
        $this->post(route('admin.hr.attendance.messages.update', $advisory), ['action' => 'save', 'body' => 'Late change'])->assertSessionHasErrors('body');
    }

    public function test_staff_ask_for_corrections_and_hr_decides(): void
    {
        $this->import(['1001,Ann,2026-06-01 08:00:00,In']);
        $ask = ['date' => '2026-06-01', 'kind' => 'times', 'start_time' => '08:00', 'end_time' => '17:00', 'reason' => 'I forgot to clock out'];
        $this->actingAs($this->ann->user)->post(route('staff.attendance.corrections.store'), $ask)->assertSessionHasNoErrors();
        $this->post(route('staff.attendance.corrections.store'), $ask)->assertSessionHasErrors('date');
        $this->post(route('staff.attendance.corrections.store'), ['date' => '2026-06-02', 'kind' => 'absent', 'reason' => 'Not allowed'])->assertSessionHasErrors('kind');
        $correction = AttendanceCorrection::sole();
        $this->post(route('admin.hr.attendance.corrections.decide', $correction), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->it)->post(route('admin.hr.attendance.corrections.decide', $correction), ['decision' => 'accept'])->assertForbidden();

        $this->actingAs($this->hr)->get(route('admin.hr.attendance.corrections'))->assertOk()->assertSee('I forgot to clock out');
        $this->post(route('admin.hr.attendance.corrections.decide', $correction), ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->post(route('admin.hr.attendance.corrections.decide', $correction), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.corrections.decide', $correction), ['decision' => 'accept'])->assertSessionHasErrors('decision');
        $this->assertSame(['attended', 480], [$this->day('2026-06-01')['status'], $this->day('2026-06-01')['worked']]);
        $adjustment = AttendanceAdjustment::sole();
        $this->assertSame(['missing_punch', 1], [$adjustment->original['status'], AttendancePunch::count()]);

        $this->delete(route('admin.hr.attendance.person.revoke', $adjustment))->assertSessionHasNoErrors();
        $this->assertSame('missing_punch', $this->day('2026-06-01')['status']);
    }

    public function test_nobody_corrects_their_own_attendance(): void
    {
        $own = Employee::create(['user_id' => $this->hr->id, 'employee_number' => 'HR1', 'status' => 'active', 'start_date' => '2025-01-01']);
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.person.adjust', $own), ['date' => '2026-06-01', 'kind' => 'present', 'reason' => 'I was here'])->assertSessionHasErrors('decision');
        $this->assertSame(0, AttendanceAdjustment::count());
    }

    public function test_clock_times_cannot_be_changed(): void
    {
        $this->import($this->rows('1001', ['2026-06-01']));
        $this->expectException(\LogicException::class);
        AttendancePunch::first()->update(['punched_at' => '2026-06-01 07:00:00']);
    }

    public function test_attendance_of_someone_who_left_can_be_deleted(): void
    {
        $ben = $this->employee('Ben Stays', '1002');
        // Cleo had number 1001 before Ann: Cleo's clock times must survive.
        $cleo = $this->employee('Cleo Before');
        AttendanceIdentity::where('device_user_id', '1001')->update(['starts_on' => '2026-06-03']);
        AttendanceIdentity::create(['device_user_id' => '1001', 'employee_id' => $cleo->id, 'ends_on' => '2026-06-02']);
        $this->import([...$this->rows('1001', $this->dates('2026-06-01', 5)), ...$this->rows('1002', $this->dates('2026-06-01', 5))]);
        $this->correct('2026-06-04', 'present');
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => '2026-06-01'])->assertSessionHasNoErrors();
        $url = route('admin.hr.attendance.people.destroy', $this->ann);

        $this->delete($url)->assertSessionHasErrors('removal'); // still employed
        $this->get(route('admin.hr.attendance.numbers'))->assertOk()->assertDontSee('Delete attendance');
        \Illuminate\Support\Facades\DB::table('staff_exits')->insert(['employee_id' => $this->ann->id, 'exit_type' => 'resignation', 'last_working_date' => '2026-06-30', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $this->ann->update(['status' => 'exited']);
        $this->get(route('admin.hr.attendance.numbers', ['show' => 'left']))->assertOk()->assertSee('Delete attendance')->assertDontSee('end'.AttendanceIdentity::where('employee_id', $ben->id)->value('id').'"', false);
        $this->actingAs($this->it)->delete($url)->assertForbidden();

        $this->actingAs($this->hr)->delete($url)->assertSessionHasNoErrors()->assertSessionHas('success');
        foreach (['punches', 'identities', 'adjustments', 'report_lines'] as $table) {
            $this->assertDatabaseMissing('attendance_'.$table, ['employee_id' => $this->ann->id]);
        }
        $this->assertSame([4, 10], [AttendancePunch::where('employee_id', $cleo->id)->count(), AttendancePunch::where('employee_id', $ben->id)->count()]);
        $this->assertSame(4, \App\Models\AttendanceImportRow::where('device_user_id', '1001')->count());
        $this->assertDatabaseHas('employees', ['id' => $this->ann->id]);

        // They worked until the end of June, but are not reported as absent.
        $this->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('attendance_report_lines', ['employee_id' => $this->ann->id]);
        $this->assertDatabaseHas('attendance_report_lines', ['employee_id' => $ben->id]);
    }

    public function test_a_number_of_nobody_can_be_deleted(): void
    {
        $this->import([...$this->rows('1001', ['2026-06-01']), ...$this->rows('77', ['2026-06-01'])]);
        $url = route('admin.hr.attendance.numbers.destroy');
        $this->delete($url, ['device_user_id' => '77'])->assertForbidden(); // the IT lead uploads, HR deletes
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.numbers'))->assertOk()->assertSee('Number 77');
        $this->delete($url, ['device_user_id' => '1001'])->assertSessionHasErrors('removal');
        $this->delete($url, ['device_user_id' => '77'])->assertSessionHasNoErrors();
        $this->assertSame(['1001'], AttendancePunch::distinct()->pluck('device_user_id')->all());
        $this->assertSame(0, \App\Models\AttendanceImportRow::where('device_user_id', '77')->count());
    }

    public function test_all_uploads_can_be_deleted_and_uploaded_again(): void
    {
        $rows = $this->rows('1001', $this->dates('2026-06-01', 5));
        $this->import($rows);
        $this->upload($this->csv($this->rows('1001', ['2026-06-08'])), 'waiting.csv');
        $this->confirmRules();
        $prepare = fn ($date) => $this->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => $date])->assertSessionHasNoErrors();
        $prepare('2026-06-01');
        $this->post(route('admin.hr.attendance.reports.verify', AttendanceReport::sole()))->assertSessionHasNoErrors();
        $prepare('2026-06-08');

        $url = route('admin.hr.attendance.imports.destroy-all');
        $this->delete($url, ['confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->it)->delete($url, ['confirm' => 'DELETE'])->assertForbidden();
        $this->assertSame(10, AttendancePunch::count());

        $this->actingAs($this->hr)->delete($url, ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [AttendancePunch::count(), AttendanceImport::count(), \App\Models\AttendanceImportRow::count()]);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(['verified'], AttendanceReport::pluck('status')->all());
        $this->assertSame(1, AttendanceIdentity::count());
        $this->import($rows);
        $this->assertSame(10, AttendancePunch::where('employee_id', $this->ann->id)->count());
    }

    public function test_staff_lists_are_by_name_and_numbered(): void
    {
        $zoe = $this->employee('Zoe Last', '0001');
        $bea = $this->employee('Bea Middle', '2000');
        $this->import([...$this->rows('1001', ['2026-06-01']), '5,Yan Nobody,2026-06-01 08:00:00,In', '6,Abe Nobody,2026-06-01 08:00:00,In']);
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.numbers'))->assertOk()
            ->assertSeeInOrder(['<td>1</td><td><strong>Abe Nobody', '<td>2</td><td><strong>Yan Nobody', '<strong>Ann Example', '<strong>Bea Middle', '<strong>Zoe Last'], false);

        foreach ([$zoe, $this->ann, $bea] as $e) {
            \App\Models\AttendanceCorrection::create(['employee_id' => $e->id, 'date' => '2026-06-01', 'kind' => 'present', 'reason' => 'Device was off', 'status' => 'pending']);
        }
        $this->get(route('admin.hr.attendance.corrections'))->assertOk()->assertSeeInOrder(['<td>1</td>', 'Ann Example', '<td>2</td>', 'Bea Middle', '<td>3</td>', 'Zoe Last'], false);
        $this->get(route('admin.hr.attendance.settings'))->assertOk();

        $this->post(route('admin.hr.attendance.reports.prepare'), ['type' => 'weekly', 'date' => '2026-06-01'])->assertSessionHasNoErrors();
        $report = AttendanceReport::sole();
        $this->get(route('admin.hr.attendance.reports.show', $report))->assertOk()->assertSeeInOrder(['<td>1</td>', 'Ann Example', '<td>2</td>', 'Bea Middle'], false);
        $csv = $this->get(route('admin.hr.attendance.reports.show', [$report, 'export' => 'csv']))->assertOk();
        $text = $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse || $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $csv->streamedContent() : $csv->getContent();
        $this->assertMatchesRegularExpression('/^"?1"?,"?Ann Example.*^"?2"?,"?Bea Middle.*^"?3"?,"?Zoe Last/ms', $text);
    }

    public function test_a_number_that_has_an_owner_can_be_matched_again_or_moved(): void
    {
        $match = fn (Employee $e, array $extra = []) => $this->actingAs($this->it)->from(route('admin.hr.attendance.numbers'))->post(route('admin.hr.attendance.numbers.match'), $extra + ['device_user_id' => '1001', 'employee_id' => $e->id]);
        $has = fn (Employee $e) => AttendancePunch::where('employee_id', $e->id)->count();
        $bea = $this->employee('Bea New');
        $this->import($this->rows('1001', $this->dates('2026-06-01', 5)));

        // The same person again, for example the form sent twice: nothing is wrong.
        $match($this->ann)->assertSessionHasNoErrors();
        $this->post(route('admin.hr.attendance.numbers.match-all'), ['matches' => [['device_user_id' => '1001', 'employee_id' => $this->ann->id]]])->assertSessionHasNoErrors();
        $this->assertSame([1, 10], [AttendanceIdentity::count(), $has($this->ann)]);

        // Somebody else: say how, and the form opens again.
        $this->followingRedirects();
        $match($bea)->assertSee('Someone (number 1001) is already matched to Ann Example')->assertSee('data-modal-autoopen', false);
        $this->followRedirects = false;
        $this->assertSame(10, $has($this->ann));

        // From a day on.
        $match($bea, ['starts_on' => '2026-06-04'])->assertSessionHasNoErrors();
        $this->assertSame([6, 4], [$has($this->ann), $has($bea)]);
        $this->assertSame('2026-06-03', AttendanceIdentity::where('employee_id', $this->ann->id)->sole()->ends_on->toDateString());
        $match($this->ann, ['starts_on' => '2026-06-02'])->assertSessionHasErrors();

        // Matched to the wrong person.
        $cat = $this->employee('Cat Right');
        $match($cat, ['move' => 1])->assertSessionHasNoErrors();
        $this->assertSame([6, 0, 4], [$has($this->ann), $has($bea), $has($cat)]);
        $this->assertDatabaseMissing('attendance_identities', ['employee_id' => $bea->id]);
    }

    public function test_times_from_before_a_first_day_can_be_matched(): void
    {
        AttendanceIdentity::query()->update(['starts_on' => '2026-06-04']);
        $bea = $this->employee('Bea Earlier');
        $this->import($this->rows('1001', $this->dates('2026-06-01', 5)));
        $all = fn (Employee $e) => $this->actingAs($this->it)->post(route('admin.hr.attendance.numbers.match-all'), ['matches' => [['device_user_id' => '1001', 'employee_id' => $e->id]]])->assertSessionHasNoErrors();
        $all($bea);
        $this->assertSame([4, 6], [AttendancePunch::where('employee_id', $this->ann->id)->count(), AttendancePunch::where('employee_id', $bea->id)->count()]);

        $this->delete(route('admin.hr.attendance.numbers.unmatch', AttendanceIdentity::where('employee_id', $bea->id)->sole()))->assertSessionHasNoErrors();
        $all($this->ann);
        $this->assertSame(10, AttendancePunch::where('employee_id', $this->ann->id)->count());
        $this->assertNull(AttendanceIdentity::sole()->starts_on);
    }

    public function test_chosen_clock_files_can_be_deleted(): void
    {
        $june = $this->import($this->rows('1001', $this->dates('2026-06-01', 3)));
        $again = $this->import($this->rows('1001', $this->dates('2026-06-03', 3))); // 3 June is in both files
        $other = $this->import($this->rows('1001', ['2026-06-10']));
        $url = route('admin.hr.attendance.imports.destroy-selected');

        $this->delete($url, ['ids' => [$june->id]])->assertForbidden();
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.imports'))->assertOk()->assertSee('data-row-select', false);
        $this->delete($url, [])->assertSessionHasErrors('ids');

        $this->delete($url, ['ids' => [$june->id, $other->id]])->assertSessionHasNoErrors();
        $this->assertSame([$again->id], AttendanceImport::pluck('id')->all());
        // The day that was in both files is still there.
        $this->assertSame(['2026-06-03', '2026-06-04', '2026-06-05'], AttendancePunch::where('employee_id', $this->ann->id)->orderBy('punched_at')->get()->map(fn ($p) => $p->punched_at->toDateString())->unique()->values()->all());
        $this->assertSame(0, \App\Models\AttendanceImportRow::where('attendance_import_id', '!=', $again->id)->count());
    }

    public function test_an_administrator_can_delete_several_numbers(): void
    {
        $this->import([...$this->rows('1001', ['2026-06-01']), ...$this->rows('77', ['2026-06-01']), ...$this->rows('078', ['2026-06-01'])]);
        $url = route('admin.hr.attendance.numbers.destroy-selected');
        $this->delete($url, ['ids' => ['77', '078']])->assertForbidden();
        $this->actingAs($this->person('super-administrator'))->delete($url, ['ids' => ['77', '1001']])->assertSessionHasErrors('removal');
        $this->assertSame(6, AttendancePunch::count()); // all of them or none
        $this->delete($url, ['ids' => ['77', '078']])->assertSessionHasNoErrors();
        $this->assertSame(['1001'], AttendancePunch::distinct()->pluck('device_user_id')->all());
    }

    public function test_everyone_sees_only_what_they_may(): void
    {
        $supervisor = $this->person();
        $this->ann->update(['supervisor_user_id' => $supervisor->id]);
        $bea = $this->employee('Bea Example', '1002');
        $report = $this->belowWeek();
        $other = $this->person();

        // A draft is for HR only.
        foreach ([$supervisor, $this->it, $other] as $user) {
            $this->actingAs($user)->get(route('admin.hr.attendance.reports.show', $report))->assertForbidden();
        }
        $this->verifyAndRelease($report);
        $this->actingAs($supervisor)->get(route('admin.hr.attendance.index'))->assertOk()->assertDontSee('Prepare report');
        $this->get(route('admin.hr.attendance.reports.show', $report))->assertOk()->assertSee('Ann Example')->assertDontSee('Bea Example')->assertDontSee('Being sent');
        $csv = $this->get(route('admin.hr.attendance.reports.show', ['report' => $report, 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ann Example', $csv);
        $this->assertStringNotContainsString('Bea Example', $csv);
        $this->get(route('admin.hr.attendance.person', $this->ann))->assertOk();
        $this->get(route('admin.hr.attendance.person', $bea))->assertForbidden();
        foreach (['imports', 'numbers', 'corrections', 'settings'] as $page) {
            $this->get(route('admin.hr.attendance.'.$page))->assertForbidden();
            $this->actingAs($this->hr)->get(route('admin.hr.attendance.'.$page))->assertOk();
            $this->actingAs($supervisor);
        }
        $this->post(route('admin.hr.attendance.person.adjust', $this->ann), ['date' => '2026-06-04', 'kind' => 'present', 'reason' => 'Trust me'])->assertForbidden();

        $this->actingAs($other)->get(route('admin.hr.attendance.index'))->assertForbidden();
        $this->get(route('admin.hr.attendance.person', $this->ann))->assertForbidden();
        $this->get(route('staff.attendance.index'))->assertOk()->assertDontSee('60.00%');
        $this->actingAs($this->it)->get(route('admin.hr.attendance.index'))->assertOk();
        $this->get(route('admin.hr.attendance.settings'))->assertForbidden();
        $this->get(route('admin.hr.attendance.corrections'))->assertForbidden();
        $this->actingAs($this->hr)->get(route('admin.hr.attendance.person', ['employee' => $this->ann, 'month' => '2026-06']))->assertOk()->assertSee('Corrections this month');
        auth()->logout();
        $this->get(route('admin.hr.attendance.index'))->assertRedirect();
    }

    public function test_working_hours_can_be_saved_and_given_to_staff(): void
    {
        $this->actingAs($this->hr)->post(route('admin.hr.attendance.settings.schedule'), ['name' => 'Short days', 'on' => [1, 2], 'start' => [1 => '09:00', 2 => '09:00'], 'end' => [1 => '13:00', 2 => ''], 'grace_minutes' => 10, 'break_minutes' => 0, 'daily_hours' => 4])->assertSessionHasErrors('start');
        $this->post(route('admin.hr.attendance.settings.schedule'), ['name' => 'Short days', 'on' => [1], 'start' => [1 => '09:00'], 'end' => [1 => '13:00'], 'grace_minutes' => 10, 'break_minutes' => 0, 'daily_hours' => 3.5])->assertSessionHasNoErrors();
        $schedule = AttendanceSchedule::sole();
        $this->assertSame(210, (int) $schedule->minimum_minutes);
        $this->post(route('admin.hr.attendance.settings.schedule'), ['name' => 'Too short', 'on' => [1], 'start' => [1 => '09:00'], 'end' => [1 => '13:00'], 'grace_minutes' => 0, 'break_minutes' => 0, 'daily_hours' => 8])->assertSessionHasErrors('daily_hours');
        $this->post(route('admin.hr.attendance.settings.assign'), ['employee_ids' => [$this->ann->id], 'attendance_schedule_id' => $schedule->id, 'starts_on' => '2026-06-08'])->assertSessionHasNoErrors();
        $this->import(['1001,A,2026-06-08 09:10:00,In', '1001,A,2026-06-08 13:00:00,Out', '1001,A,2026-06-15 09:11:00,In', '1001,A,2026-06-15 13:00:00,Out']);
        $this->assertSame([0, 11, 'off', 'no_record'], [$this->day('2026-06-08')['late'], $this->day('2026-06-15')['late'], $this->day('2026-06-09')['status'], $this->day('2026-06-02')['status']]);
        $this->actingAs($this->hr)->delete(route('admin.hr.attendance.settings.schedule.destroy', $schedule))->assertSessionHasErrors('schedule');
        $this->get(route('admin.hr.attendance.settings'))->assertOk()->assertSee('Short days');
    }

    public function test_weeks_follow_the_chosen_first_day(): void
    {
        $period = fn ($date) => array_map(fn ($d) => $d->toDateString(), app(AttendanceReports::class)->period('weekly', $date));
        $this->assertSame(['2026-06-01', '2026-06-07'], $period('2026-06-07'));
        $this->confirmRules(['week_starts' => 7]);
        $this->assertSame(['2026-06-07', '2026-06-13'], $period('2026-06-07'));
        $this->assertSame(80, (int) app(AttendanceSettings::class)->get('target'));
    }

    public function test_a_large_file_is_imported_in_good_time(): void
    {
        $rows = [];
        foreach (range(1, 100) as $n) {
            array_push($rows, ...$this->rows((string) (5000 + $n), $this->dates('2026-05-01', 30)));
        }
        $start = microtime(true);
        $this->assertSame(6000, $this->import($rows)->rows_accepted);
        $this->assertSame(6000, AttendancePunch::count());
        $this->assertLessThan(20, microtime(true) - $start);
    }
}
