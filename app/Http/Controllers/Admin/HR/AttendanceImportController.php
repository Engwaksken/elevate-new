<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\AttendanceIdentity;
use App\Models\AttendanceImport;
use App\Models\AttendanceImportRow;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Services\Attendance\AttendanceImporter;
use App\Services\Attendance\AttendanceRemoval;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\AttendanceWeeks;
use App\Support\AttendanceAccess;
use App\Support\ManyFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bringing in the clocking device's file and saying whose number is whose. HR and the IT Lead. */
class AttendanceImportController extends Controller
{
    use ExportsTables;

    public function __construct(private AttendanceImporter $importer) {}

    public function index(Request $request)
    {
        $this->authorise($request);

        return view('admin.hr.attendance.imports', [
            'imports' => AttendanceImport::with('user:id,name')->where('status', '!=', 'discarded')->latest('id')->paginate(15),
            'unmatched' => AttendancePunch::whereNull('employee_id')->distinct()->count('device_user_id'),
            'manages' => AttendanceAccess::manages($request->user()), 'times' => AttendancePunch::count(),
        ]);
    }

    public function template(Request $request)
    {
        $this->authorise($request);

        return response("Person ID,Name,Date Time,Event,Device\r\n1001,Example Person,2026-01-05 08:02:00,In,Main entrance\r\n1001,Example Person,2026-01-05 17:05:00,Out,Main entrance\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="attendance-template.csv"']);
    }

    public function store(Request $request)
    {
        $this->authorise($request);
        $request->validate(['file' => ['required', ManyFiles::rule(['max:5120', 'extensions:csv,txt'])]]);
        $files = ManyFiles::from($request, 'file');
        if (count($files) === 1) {
            return $this->opened($this->importer->importKnown($this->importer->upload($files[0], $request->user()), $request->user()));
        }

        // One unusable file does not stop the others.
        $done = $waiting = 0;
        $problems = [];
        foreach ($files as $file) {
            try {
                $import = $this->importer->importKnown($this->importer->upload($file, $request->user()), $request->user());
                $import->status === 'imported' ? $done++ : $waiting++;
            } catch (ValidationException $e) {
                $problems[] = $file->getClientOriginalName().': '.collect($e->errors())->flatten()->first();
            }
        }
        $back = redirect()->route('admin.hr.attendance.imports');
        if ($done || $waiting) {
            $back->with('success', trim(($done ? "{$done} file(s) imported. Press View attendance to see who clocked in." : '').($waiting ? " {$waiting} file(s) not imported yet: press Continue on each one." : '')));
        }

        return $problems ? $back->withErrors(['file' => $problems]) : $back;
    }

    public function show(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);
        abort_if($import->status === 'discarded', 404);
        $matching = $import->status === 'uploaded' || ($import->status === 'preview' && $request->boolean('columns'));
        if ($import->status === 'imported' && ! $request->has('rows')) {
            return $this->attendance($request, $import);
        }
        $status = in_array($request->query('rows'), ['ready', 'duplicate', 'rejected'], true) ? $request->query('rows') : null;
        $rows = $import->rows()->when($status, fn ($q) => $q->where('status', $status))->orderBy('row_number');

        if (! $matching && $format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Clock file '.$import->id.' rows', $rows, [
                'Row' => 'row_number', 'Number' => 'device_user_id', 'Name' => 'person_name', 'Clock times' => fn (AttendanceImportRow $r) => implode(', ', array_column($r->punches ?? [], 'at')),
                'Result' => fn ($r) => ['ready' => 'New', 'duplicate' => 'Duplicate', 'rejected' => 'Not usable'][$r->status], 'Problem' => 'message', 'As in the file' => fn ($r) => implode(' | ', $r->source),
            ]);
        }

        return view('admin.hr.attendance.import', [
            'import' => $import, 'matching' => $matching, 'outline' => $matching ? $this->importer->outline($import) : null,
            'rows' => $matching ? null : $rows->paginate(50)->withQueryString(),
            'known' => $matching ? [] : AttendanceIdentity::pluck('device_user_id')->all(),
        ]);
    }

    /** The attendance of an imported file, or the step the file is waiting at. */
    private function opened(AttendanceImport $import)
    {
        $to = redirect()->route('admin.hr.attendance.imports.show', $import);

        return $import->status === 'imported' ? $to->with('success', 'Imported. These are the days each person attended.') : $to;
    }

    public function importNow(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);

        return $this->opened($this->importer->importKnown($import, $request->user()));
    }

    public function preview(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);
        $data = $request->validate([
            'mapping' => ['required', 'array:'.implode(',', array_keys(AttendanceImporter::FIELDS))], 'mapping.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'date_format' => ['required', Rule::in(array_keys(AttendanceImporter::DATE_FORMATS))], 'timezone' => ['required', 'timezone'],
        ]);
        $this->importer->preview($import, $data['mapping'], $data['date_format'], $data['timezone']);

        return redirect()->route('admin.hr.attendance.imports.show', $import);
    }

    public function commit(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);
        $import = $this->importer->commit($import, $request->user());

        return $this->opened($import);
    }

    private function attendance(Request $request, AttendanceImport $import)
    {
        $numbers = $import->rows()->where('status', '!=', 'rejected')->distinct()->pluck('device_user_id')->all();
        $from = CarbonImmutable::parse($import->period_start ?? $import->created_at);

        return $this->weeks($request, $from, CarbonImmutable::parse($import->period_end ?? $from), $import, $numbers);
    }

    /** Everybody's weeks in a month, from all the clock files. Opens at the newest month there is. */
    public function weekly(Request $request)
    {
        $this->authorise($request);
        $month = $this->month($request);

        return $this->weeks($request, $month, $month->endOfMonth());
    }

    /** The month asked for, else the newest month in the clock files. */
    private function month(Request $request): CarbonImmutable
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return CarbonImmutable::parse(isset($data['month']) ? $data['month'].'-01' : (AttendanceImport::where('status', 'imported')->max('period_end') ?? now()))->startOfMonth();
    }

    /** The weeks of one month, or of three months up to it, in charts. */
    public function summary(Request $request, AttendanceWeeks $weeks)
    {
        $this->authorise($request);
        $month = $this->month($request);
        $months = (int) ($request->validate(['months' => ['nullable', 'in:1,3']])['months'] ?? 1);
        $from = $month->subMonths($months - 1);
        $period = ($months > 1 ? $from->format('F Y').' to ' : '').$month->format('F Y');
        $data = $weeks->between($from, $month->endOfMonth(), null, $search = $this->search($request));
        $summary = $weeks->summary($data);
        if ($format = $this->exportFormat($request)) {
            $clock = fn (int $m) => sprintf('%d:%02d', intdiv($m, 60), $m % 60);

            return $this->exportTable($format, 'Attendance summary '.$period, $summary['people']->map(fn ($p, $i) => $p + ['no' => $i + 1])->values(), ['No.' => 'no', 'Name' => 'name', 'Days attended' => 'attended', 'Days under daily hours' => 'short', 'Missing a clock time' => fn ($p) => $p['parts']['missing'], 'Days absent' => fn ($p) => $p['parts']['absent'], 'Days on leave' => fn ($p) => $p['parts']['leave'],
                'Days counted' => 'counted', 'Attendance' => fn ($p) => $p['percent'] === null ? ($p['leave'] ? 'On leave' : '') : $p['percent'].'%', 'Hours' => fn ($p) => $clock($p['minutes']), 'Extra hours' => fn ($p) => $clock($p['extra'])], ['Period' => $period] + array_filter(['Search' => $search]));
        }

        return view('admin.hr.attendance.summary', ['weeks' => $data['weeks'], 'all' => $data['all'], 'total' => $data['total'], 'summary' => $summary, 'search' => $search, 'month' => $month, 'months' => $months, 'period' => $period, 'daily' => app(AttendanceSettings::class)->defaultSchedule()->minimum_minutes, 'target' => app(AttendanceSettings::class)->targetHundredths() / 100]);
    }

    private function weeks(Request $request, CarbonImmutable $from, CarbonImmutable $to, ?AttendanceImport $import = null, ?array $numbers = null)
    {
        $data = app(AttendanceWeeks::class)->between($from, $to, $numbers, $search = $this->search($request));
        if ($format = $this->exportFormat($request)) {
            $lines = $data['people']->flatMap(fn ($p, $i) => collect($p['weeks'])->map(fn ($f, $key) => $f + ['no' => $i + 1, 'name' => $p['name'], 'week' => $data['weeks'][$key]['label']])->values());
            $day = fn (int $n) => function ($f) use ($n) {
                $d = array_values($f['days'])[$n];

                return $d['in'] || $d['out'] ? ($d['in'] ?? '?').' - '.($d['out'] ?? '?') : ['absent' => 'Absent', 'holiday' => 'Holiday', 'leave' => 'Leave'][$d['state']] ?? '';
            };

            return $this->exportTable($format, 'Weekly attendance '.($import?->file_name ?? $from->format('F Y')), $lines, ['No.' => 'no', 'Name' => 'name', 'Week' => 'week', 'Mon' => $day(0), 'Tue' => $day(1), 'Wed' => $day(2), 'Thu' => $day(3), 'Fri' => $day(4),
                'Days attended' => 'attended', 'Days counted' => 'counted', 'Days on leave' => 'leave', 'Attendance' => fn ($f) => $f['percent'] === null ? ($f['leave'] ? 'On leave' : '') : $f['percent'].'%', 'Hours' => fn ($f) => sprintf('%d:%02d', intdiv($f['minutes'], 60), $f['minutes'] % 60), 'Days under daily hours' => 'short', 'Extra hours' => fn ($f) => sprintf('%d:%02d', intdiv($f['extra'], 60), $f['extra'] % 60)], array_filter(['Search' => $search]));
        }

        return view('admin.hr.attendance.weekly', $data + ['search' => $search, 'import' => $import, 'month' => $from, 'manages' => AttendanceAccess::manages($request->user()), 'daily' => app(AttendanceSettings::class)->defaultSchedule()->minimum_minutes, 'target' => number_format(app(AttendanceSettings::class)->targetHundredths() / 100, 2, '.', '')]);
    }

    public function destroy(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);
        $this->importer->discard($import);

        return redirect()->route('admin.hr.attendance.imports')->with('success', 'The file was dropped. Nothing was imported from it.');
    }

    public function numbers(Request $request)
    {
        $this->authorise($request);
        $unmatched = AttendancePunch::whereNull('employee_id')->selectRaw('device_user_id, count(*) as times, min(punched_at) as first_at, max(punched_at) as last_at')->groupBy('device_user_id')->orderBy('device_user_id')->get();
        $device = $this->importer->deviceNames();
        $names = $device->only($unmatched->pluck('device_user_id')->all());
        $employees = Employee::working();
        // By name; numbers without a name come last.
        $unmatched = $unmatched->sortBy(fn ($u) => [isset($names[$u->device_user_id]) ? 0 : 1, mb_strtolower($names[$u->device_user_id] ?? ''), $u->device_user_id])->values();

        return view('admin.hr.attendance.numbers', [
            'device' => $device, 'unmatched' => $unmatched, 'names' => $names, 'suggested' => $this->importer->suggestPeople($names->all(), $employees),
            'identities' => AttendanceIdentity::with('employee.user:id,name')->when($request->query('show') === 'left', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('status', 'exited')))->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($q) => $q->where('device_user_id', 'like', "%{$s}%")->orWhereIn('device_user_id', AttendanceImportRow::where('person_name', 'like', "%{$s}%")->select('device_user_id'))->orWhereHas('employee.user', fn ($u) => $u->where('name', 'like', "%{$s}%"))))->orderBy(Employee::nameOf('attendance_identities.employee_id'))->orderBy('device_user_id')->paginate(30)->withQueryString(),
            'employees' => $employees, 'manages' => AttendanceAccess::manages($request->user()),
        ]);
    }

    public function match(Request $request)
    {
        $this->authorise($request);
        $data = $request->validate(['device_user_id' => ['required', 'string', 'max:64'], 'employee_id' => ['required', 'integer', 'exists:employees,id'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'move' => ['nullable', 'boolean']]);
        $this->importer->match(trim($data['device_user_id']), (int) $data['employee_id'], $data['starts_on'] ?? null, $request->user(), $request->boolean('move'));

        return back()->with('success', 'The staff member was matched. Their clock times now count.');
    }

    /** Several numbers at once, from the list of numbers that belong to nobody yet. */
    public function matchAll(Request $request)
    {
        $this->authorise($request);
        $data = $request->validate([
            'matches' => ['required', 'array', 'max:500'], 'matches.*.device_user_id' => ['required', 'string', 'max:64', 'distinct'],
            'matches.*.employee_id' => ['nullable', 'integer', 'distinct', 'exists:employees,id'],
        ], ['matches.*.employee_id.distinct' => 'The same staff member is chosen for two numbers. Match the second number on its own if they really have two.']);
        $chosen = array_filter($data['matches'], fn ($m) => filled($m['employee_id'] ?? null));
        if (! $chosen) {
            return back()->withErrors(['matches' => 'Choose a staff member for at least one number.']);
        }
        $this->importer->matchMany(array_column($chosen, 'employee_id', 'device_user_id'), $request->user());

        return back()->with('success', count($chosen).' staff member(s) matched. Their clock times now count.');
    }

    public function unmatch(Request $request, AttendanceIdentity $identity)
    {
        $this->authorise($request);
        $data = $request->validate(['last_day' => ['nullable', 'date_format:Y-m-d']]);
        $this->importer->unmatch($identity, $data['last_day'] ?? null);

        return back()->with('success', ($data['last_day'] ?? null) ? 'The last day was saved.' : 'The match was removed.');
    }

    /** Someone who left: their number, clock times and corrections are deleted. HR only. */
    public function destroyPerson(Request $request, Employee $employee, AttendanceRemoval $removal)
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
        $times = $removal->person($employee);

        return back()->with('success', "Attendance of {$employee->user?->name} was deleted, with ".number_format($times).' clock time(s).');
    }

    public function destroyNumber(Request $request, AttendanceRemoval $removal)
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
        $number = $request->validate(['device_user_id' => ['required', 'string', 'max:64']])['device_user_id'];
        $times = $removal->number($number);

        return back()->with('success', "Number {$number} was deleted, with ".number_format($times).' clock time(s).');
    }

    public function destroyNumbers(Request $request, AttendanceRemoval $removal)
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
        $numbers = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string', 'max:64', 'distinct']])['ids'];
        $times = DB::transaction(fn () => array_sum(array_map(fn ($n) => $removal->number($n), $numbers)));

        return back()->with('success', count($numbers).' number(s) deleted, with '.number_format($times).' clock time(s).');
    }

    /** The clock files ticked in the list. */
    public function destroySelected(Request $request, AttendanceRemoval $removal)
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']])['ids'];
        [$files, $times] = $removal->files($ids);

        return back()->with('success', $files.' clock file(s) deleted, with '.number_format($times).' clock time(s). Prepare draft reports for those days again.');
    }

    public function destroyAll(Request $request, AttendanceRemoval $removal)
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
        $request->validate(['confirm' => ['required', 'in:DELETE']], ['confirm.*' => 'Type DELETE in capital letters to confirm.']);
        $times = $removal->everything();

        return redirect()->route('admin.hr.attendance.imports')->with('success', 'All uploaded attendance was deleted: '.number_format($times).' clock time(s).');
    }

    private function search(Request $request): string
    {
        return trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));
    }

    private function authorise(Request $request): void
    {
        abort_unless(AttendanceAccess::imports($request->user()), 403);
    }
}
