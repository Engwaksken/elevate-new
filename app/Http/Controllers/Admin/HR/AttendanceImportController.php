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
use App\Support\AttendanceAccess;
use App\Support\ManyFiles;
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
            return redirect()->route('admin.hr.attendance.imports.show', $this->importer->upload($files[0], $request->user()));
        }

        // One unusable file does not stop the others.
        $done = 0;
        $problems = [];
        foreach ($files as $file) {
            try {
                $this->importer->upload($file, $request->user());
                $done++;
            } catch (ValidationException $e) {
                $problems[] = $file->getClientOriginalName().': '.collect($e->errors())->flatten()->first();
            }
        }
        $back = redirect()->route('admin.hr.attendance.imports');
        if ($done) {
            $back->with('success', "{$done} file(s) uploaded. Press Continue on each one to check and import it.");
        }

        return $problems ? $back->withErrors(['file' => $problems]) : $back;
    }

    public function show(Request $request, AttendanceImport $import)
    {
        $this->authorise($request);
        abort_if($import->status === 'discarded', 404);
        $matching = $import->status === 'uploaded' || ($import->status === 'preview' && $request->boolean('columns'));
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

        return redirect()->route($import->rows_unmatched ? 'admin.hr.attendance.numbers' : 'admin.hr.attendance.imports')->with('success', 'Imported '.$import->rows_accepted.' row(s).'.($import->rows_unmatched ? ' Now say whose numbers these are.' : ''));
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
        $names = AttendanceImportRow::whereIn('device_user_id', $unmatched->pluck('device_user_id'))->whereNotNull('person_name')->orderBy('id')->pluck('person_name', 'device_user_id');
        // By name; numbers without a name come last.
        $unmatched = $unmatched->sortBy(fn ($u) => [isset($names[$u->device_user_id]) ? 0 : 1, mb_strtolower($names[$u->device_user_id] ?? ''), $u->device_user_id])->values();

        return view('admin.hr.attendance.numbers', [
            'unmatched' => $unmatched, 'names' => $names, 'suggested' => $this->importer->suggestPeople($names->all(), $this->employees()),
            'identities' => AttendanceIdentity::with('employee.user:id,name')->when($request->query('show') === 'left', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('status', 'exited')))->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($q) => $q->where('device_user_id', 'like', "%{$s}%")->orWhereHas('employee.user', fn ($u) => $u->where('name', 'like', "%{$s}%"))))->orderBy(Employee::nameOf('attendance_identities.employee_id'))->orderBy('device_user_id')->paginate(30)->withQueryString(),
            'employees' => $this->employees(), 'manages' => AttendanceAccess::manages($request->user()),
        ]);
    }

    public function match(Request $request)
    {
        $this->authorise($request);
        $data = $request->validate(['device_user_id' => ['required', 'string', 'max:64'], 'employee_id' => ['required', 'integer', 'exists:employees,id'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'move' => ['nullable', 'boolean']]);
        $this->importer->match(trim($data['device_user_id']), (int) $data['employee_id'], $data['starts_on'] ?? null, $request->user(), $request->boolean('move'));

        return back()->with('success', 'Number '.$data['device_user_id'].' was matched.');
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

        return back()->with('success', count($chosen).' number(s) matched. Their clock times now count.');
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

    private function employees()
    {
        return Employee::with('user:id,name')->whereHas('user')->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'exited'))->get()->sortBy('user.name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    private function authorise(Request $request): void
    {
        abort_unless(AttendanceAccess::imports($request->user()), 403);
    }
}
