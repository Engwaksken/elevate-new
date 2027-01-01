<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\AdministrationEntry;
use App\Models\AssetMaintenance;
use App\Models\Branch;
use App\Models\OperationsRecord;
use App\Models\RoomBooking;
use App\Models\Supplier;
use App\Support\AdministrationAccess;
use App\Support\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The office administration registers: visitors, utilities, buildings, security, safety and maintenance. */
class AdministrationRegisterController extends Controller
{
    use ExportsTables;

    private const DISK = 'local';

    public function index(Request $request, string $register)
    {
        $definition = $this->open($request, $register);
        $status = (string) $request->query('status', '');
        $query = AdministrationEntry::where('register', $register)->with(['building:id,title', 'branch:id,name', 'responsible:id,name'])
            ->when($status === 'attention', fn ($q) => $q->whereNotIn('status', $definition['done']))
            ->when($status === 'overdue', fn ($q) => $q->whereNotIn('status', $definition['done'])->whereDate('due_date', '<', today()))
            ->when(in_array($status, $definition['statuses'], true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('category'), fn ($q) => $q->where('category', (string) $request->query('category')))
            ->when($request->filled('branch'), fn ($q) => $q->where('branch_id', $request->integer('branch')))
            ->when($request->filled('building'), fn ($q) => $q->where('building_id', $request->integer('building')))
            ->when($request->date('from'), fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
            ->when($request->date('to'), fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('provider', 'like', "%{$s}%")
                ->orWhere('notes', 'like', "%{$s}%")->orWhere('data', 'like', "%{$s}%")->orWhereHas('responsible', fn ($p) => $p->where('name', 'like', "%{$s}%"))))
            ->when(isset($definition['date']), fn ($q) => $q->orderByDesc('entry_date'), fn ($q) => $q->orderByDesc('due_date'))->orderByDesc('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, $definition['label'], $query, $this->columns($definition));
        }

        $all = AdministrationEntry::where('register', $register);
        $open = fn () => (clone $all)->whereNotIn('status', $definition['done']);

        return view('admin.administration.index', [
            'key' => $register, 'register' => $definition, 'status' => $status, 'entries' => $query->paginate(25)->withQueryString(),
            'stats' => ['total' => (clone $all)->count(), 'open' => $open()->count(),
                'overdue' => isset($definition['due']) ? $open()->whereDate('due_date', '<', today())->count() : null,
                'soon' => isset($definition['due']) ? $open()->whereBetween('due_date', [today()->toDateString(), today()->addDays(30)->toDateString()])->count() : null],
        ] + $this->formData($request));
    }

    public function show(Request $request, AdministrationEntry $entry)
    {
        $definition = $this->open($request, $entry->register);

        return view('admin.administration.show', ['key' => $entry->register, 'register' => $definition,
            'entry' => $entry->load(['building', 'branch', 'responsible:id,name', 'creator:id,name'])] + $this->formData($request));
    }

    public function store(Request $request, string $register)
    {
        $definition = $this->open($request, $register, true);
        $entry = AdministrationEntry::create($this->validated($request, $definition) + ['register' => $register, 'created_by' => $request->user()->id]);
        $entry->keepMoreFiles(array_slice(\App\Support\ManyFiles::from($request, 'file'), 1), 'administration');
        $next = $entry->renew($request->user());

        return redirect()->route('admin.administration.registers.index', $register)->with('success', "{$entry->title} saved.".$this->nextNote($next));
    }

    public function update(Request $request, AdministrationEntry $entry)
    {
        $definition = $this->open($request, $entry->register, true);
        $data = $this->validated($request, $definition, $entry);
        $old = isset($data['file_path']) ? $entry->file_path : null;
        $entry->fill($data);
        if ($entry->isDirty('due_date')) {
            $entry->reminded_at = null;
        }
        $entry->save();
        if (isset($data['file_path'])) {
            $entry->keepMoreFiles(array_slice(\App\Support\ManyFiles::from($request, 'file'), 1), 'administration');
        }
        if ($old) {
            Storage::disk(self::DISK)->delete($old);
        }

        return redirect()->route('admin.administration.registers.show', $entry)->with('success', 'Changes saved.'.$this->nextNote($entry->renew($request->user())));
    }

    /** The one-click next step: sign a visitor out, mark a bill paid or a service done. */
    public function step(Request $request, AdministrationEntry $entry)
    {
        $this->open($request, $entry->register, true);
        $definition = $entry->definition();
        if (! empty($definition['amount_needed']) && $entry->amount === null && ($entry->step()[1] ?? null) === $definition['spend']) {
            return redirect()->route('admin.administration.registers.show', $entry)->with('error', 'Edit the entry and add the amount first.');
        }
        [$next, $to] = DB::transaction(function () use ($request, $entry) {
            $entry = AdministrationEntry::lockForUpdate()->findOrFail($entry->id);
            // The button names the status it was shown for, so a second click does not skip a step.
            abort_if(! $entry->step() || $request->input('from') !== $entry->status, 409, 'This entry has just changed. Open it again.');
            [, $to, $stamp] = $entry->step();
            $entry->status = $to;
            if ($stamp === '@date') {
                $entry->entry_date ??= today();
            } elseif ($stamp) {
                $type = $entry->definition()['fields'][$stamp][1];
                $entry->data = array_merge($entry->data ?? [], [$stamp => now()->format(['time' => 'H:i', 'date' => 'Y-m-d', 'datetime' => 'Y-m-d\TH:i'][$type])]);
            }
            $entry->save();

            return [$entry->renew($request->user()), $to];
        });

        return back()->with('success', "{$entry->title}: {$to}.".$this->nextNote($next));
    }

    /** For an entry made by mistake. The audit log keeps what it said. */
    public function destroy(Request $request, AdministrationEntry $entry)
    {
        $this->open($request, $entry->register, true);
        if ($entry->register === 'buildings' && AdministrationEntry::where('building_id', $entry->id)->exists()) {
            return back()->with('error', 'Other entries belong to this building. Mark it Closed instead.');
        }
        if ($entry->register === 'meeting_rooms' && RoomBooking::ready() && RoomBooking::where('room_id', $entry->id)->exists()) {
            return back()->with('error', 'This room has bookings. Mark it Not available instead.');
        }
        $entry->delete();
        if ($entry->file_path) {
            Storage::disk(self::DISK)->delete($entry->file_path);
        }

        return redirect()->route('admin.administration.registers.index', $entry->register)->with('success', 'Entry deleted.');
    }

    public function file(Request $request, AdministrationEntry $entry)
    {
        $this->open($request, $entry->register);
        if ($more = $entry->furtherFile($request->query('more'))) {
            return $more->send();
        }
        abort_unless($entry->file_path && Storage::disk(self::DISK)->exists($entry->file_path), 404);

        return Storage::disk(self::DISK)->download($entry->file_path, Str::ascii($entry->file_name ?: 'file'), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Every register on one page: what is open, late, due soon and spent in the year. */
    public function reports(Request $request)
    {
        abort_unless(AdministrationAccess::views($request->user()), 403);
        $year = $this->year($request);
        $entries = AdministrationEntry::get(['id', 'register', 'status', 'entry_date', 'due_date', 'amount', 'created_at'])->groupBy('register');
        $sections = [];
        foreach (config('administration.sections') as $section) {
            foreach ($section[2] as $item) {
                if ($item[1]) {
                    $sections[$item[1]] ??= $section[0];
                }
            }
        }
        $rows = collect(config('administration.registers'))->filter(fn ($d, $key) => AdministrationAccess::opens($request->user(), $key))->map(function ($d, $key) use ($entries, $sections, $year) {
            $mine = $entries->get($key, collect());
            $open = $mine->filter(fn ($e) => $e->isOpen());
            $day = fn ($e) => $e->entry_date ?? $e->due_date ?? $e->created_at;

            return (object) ['key' => $key, 'section' => $sections[$key] ?? '', 'label' => $d['label'], 'total' => $mine->count(), 'year' => $mine->filter(fn ($e) => $day($e)->year === $year)->count(),
                'open' => $open->count(), 'overdue' => $open->filter(fn ($e) => $e->isOverdue())->count(),
                'soon' => $open->filter(fn ($e) => $e->due_date && $e->due_date->betweenIncluded(today(), today()->addDays(30)))->count(),
                'spent' => isset($d['spend']) ? (float) $mine->filter(fn ($e) => $e->status === $d['spend'] && $day($e)->year === $year)->sum('amount') : null];
        })->sortBy(fn ($r) => array_search($r->section, array_column(config('administration.sections'), 0), true))->values();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, "Administration Report {$year}", $rows, ['Area' => 'section', 'Register' => 'label', 'Entries' => 'total', "Entries in {$year}" => 'year', 'Needs attention' => 'open', 'Overdue' => 'overdue', 'Due in 30 days' => 'soon',
                "Spent in {$year} (UGX)" => fn ($r) => $r->spent === null ? '' : number_format($r->spent, 2)]);
        }

        return view('admin.administration.reports', ['rows' => $rows, 'year' => $year]);
    }

    /** Finished maintenance from every source, with what it cost: assets, requests, servicing and repairs. */
    public function maintenance(Request $request)
    {
        abort_unless(AdministrationAccess::views($request->user()), 403);
        $year = $this->year($request);
        $names = ['Equipment', 'Maintenance request', 'Preventive maintenance', 'Building repairs'];
        $source = in_array($request->query('source'), $names, true) ? $request->query('source') : null;

        $rows = collect();
        foreach (AssetMaintenance::with('asset:id,asset_code,description')->where('status', 'completed')->whereYear('completed_date', $year)->get() as $m) {
            $rows->push((object) ['date' => $m->completed_date, 'source' => $names[0], 'title' => trim($m->asset?->asset_code.' '.$m->asset?->description), 'work' => $m->resolution ?: $m->issue_description ?: $m->maintenance_type,
                'provider' => $m->supplier_id, 'cost' => $m->cost, 'currency' => $m->currency ?: 'UGX', 'url' => $request->user()->hasPermission('assets.view') ? route('admin.assets.index', ['search' => $m->asset?->asset_code]) : null]);
        }
        $suppliers = Supplier::whereIn('id', $rows->pluck('provider')->filter()->unique())->pluck('name', 'id');
        $rows->each(fn ($r) => $r->provider = $suppliers[$r->provider] ?? null);

        // Everyone with this page sees the totals; the records themselves keep their own access rules.
        foreach (OperationsRecord::where('kind', 'admin')->where('category', 'Maintenance')->whereIn('status', ['completed', 'closed'])->whereYear('completed_at', $year)->get() as $r) {
            $rows->push((object) ['date' => $r->completed_at, 'source' => $names[1], 'title' => $r->title, 'work' => $r->reference, 'provider' => null, 'cost' => $r->actual_cost, 'currency' => $r->currency,
                'url' => OperationsAccess::manages($request->user()) ? route('admin.operations.records.show', $r) : null]);
        }
        foreach (array_filter(config('administration.registers'), fn ($d) => ! empty($d['maintenance'])) as $key => $d) {
            foreach (AdministrationEntry::where('register', $key)->where('status', $d['spend'])->get() as $e) {
                $date = $e->entry_date ?? $e->updated_at;
                if ($date->year === $year) {
                    $rows->push((object) ['date' => $date, 'source' => $d['label'], 'title' => $e->title, 'work' => $e->data['work'] ?? $e->category, 'provider' => $e->provider, 'cost' => $e->amount, 'currency' => 'UGX', 'url' => route('admin.administration.registers.show', $e)]);
                }
            }
        }
        $rows = $rows->when($source, fn ($c) => $c->where('source', $source))->sortByDesc('date')->values();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, "Maintenance History {$year}", $rows, ['Date' => fn ($r) => $r->date->format('d M Y'), 'Source' => 'source', 'Item' => 'title', 'Work' => 'work', 'Done by' => 'provider', 'Currency' => 'currency',
                'Cost' => fn ($r) => $r->cost === null ? '' : number_format((float) $r->cost, 2)]);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('admin.administration.maintenance', [
            'year' => $year, 'source' => $source, 'sources' => $names, 'spending' => $request->query('view') === 'spending',
            'totals' => $rows->groupBy('currency')->map(fn ($g) => $g->sum(fn ($r) => (float) $r->cost)), 'unpriced' => $rows->whereNull('cost')->count(),
            // month => currency => total
            'months' => $rows->groupBy(fn ($r) => $r->date->month)->sortKeys()->map(fn ($g) => ['jobs' => $g->count(), 'totals' => $g->groupBy('currency')->map(fn ($c) => $c->sum(fn ($r) => (float) $r->cost))]),
            'bySource' => $rows->groupBy('source')->map(fn ($g) => ['jobs' => $g->count(), 'totals' => $g->groupBy('currency')->map(fn ($c) => $c->sum(fn ($r) => (float) $r->cost))]),
            'jobs' => new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, ['path' => $request->url(), 'query' => $request->query()]),
        ]);
    }

    private function open(Request $request, string $register, bool $write = false): array
    {
        $definition = config("administration.registers.{$register}");
        abort_unless($definition, 404);
        abort_unless(AdministrationAccess::opens($request->user(), $register) && (! $write || AdministrationAccess::manages($request->user())), 403);

        return $definition;
    }

    private function year(Request $request): int
    {
        return min(max($request->integer('year') ?: now()->year, 2020), now()->year);
    }

    private function nextNote(?AdministrationEntry $next): string
    {
        return $next ? ' The next one is due '.$next->due_date->format('d M Y').'.' : '';
    }

    private function formData(Request $request): array
    {
        return [
            'manages' => AdministrationAccess::manages($request->user()),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'buildings' => AdministrationEntry::where('register', 'buildings')->orderBy('title')->get(['id', 'title']),
            'staff' => OperationsAccess::staff()->get(['id', 'name']),
            'providers' => AdministrationEntry::where('register', 'service_providers')->pluck('title')->merge(Supplier::where('status', 'approved')->pluck('name'))->unique()->sort()->values(),
        ];
    }

    private function validated(Request $request, array $definition, ?AdministrationEntry $entry = null): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in($definition['statuses'])],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', \App\Support\ManyFiles::rule(['mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'])],
        ];
        $names = ['title' => lcfirst($definition['title']), 'branch_id' => 'branch'];
        if (isset($definition['categories'])) {
            $rules['category'] = ['required', Rule::in($definition['categories'][1])];
            $names['category'] = lcfirst($definition['categories'][0]);
        }
        if (! empty($definition['building'])) {
            $rules['building_id'] = ['nullable', 'integer', Rule::exists('administration_entries', 'id')->where('register', 'buildings')];
        }
        if (isset($definition['provider'])) {
            $rules['provider'] = ['nullable', 'string', 'max:255'];
        }
        if (isset($definition['person'])) {
            // Somebody who has since left stays on an old entry.
            $rules['responsible_user_id'] = ['nullable', 'integer', Rule::in(OperationsAccess::staff()->pluck('id')->push($entry?->responsible_user_id)->filter()->all())];
            $names['responsible_user_id'] = lcfirst($definition['person']);
        }
        if (isset($definition['date'])) {
            $rules['entry_date'] = [empty($definition['today']) ? 'nullable' : 'required', 'date'];
            $names['entry_date'] = lcfirst($definition['date']);
        }
        if (isset($definition['due'])) {
            $rules['due_date'] = ['nullable', 'date', 'required_with:repeat_months'];
            $names['due_date'] = lcfirst($definition['due']);
        }
        if (! empty($definition['repeat'])) {
            $rules['repeat_months'] = ['nullable', Rule::in(array_keys(config('administration.repeats')))];
            $names['repeat_months'] = 'repeat';
        }
        if (isset($definition['amount'])) {
            $rules['amount'] = [! empty($definition['amount_needed']) && $request->input('status') === $definition['spend'] ? 'required' : 'nullable', 'numeric', 'min:0', 'max:9999999999999'];
        }
        foreach ($definition['fields'] as $field => $f) {
            $rules["data.{$field}"] = ['nullable', ...match ($f[1]) {
                'number' => ['numeric', 'min:0', 'max:9999999999'],
                'select' => [Rule::in($f[2])],
                'date' => ['date_format:Y-m-d'],
                'datetime' => ['date_format:Y-m-d\TH:i'],
                'time' => ['date_format:H:i'],
                'textarea' => ['string', 'max:5000'],
                default => ['string', 'max:255'],
            }];
            $names["data.{$field}"] = lcfirst($f[0]);
        }
        $data = $request->validate($rules, [], $names);
        $data['data'] = array_filter($data['data'] ?? [], fn ($v) => filled($v)) ?: null;
        unset($data['file']);
        if ($file = \App\Support\ManyFiles::from($request, 'file')[0] ?? null) {
            $data += ['file_path' => $file->store('administration', self::DISK), 'file_name' => Str::limit($file->getClientOriginalName(), 200, '')];
        }

        return $data;
    }

    private function columns(array $d): array
    {
        $columns = [$d['title'] => 'title'];
        if (isset($d['categories'])) {
            $columns[$d['categories'][0]] = 'category';
        }
        foreach (['date' => 'entry_date', 'due' => 'due_date'] as $k => $field) {
            if (isset($d[$k])) {
                $columns[$d[$k]] = fn ($e) => $e->{$field}?->format('d M Y');
            }
        }
        foreach ($d['fields'] as $field => $f) {
            $columns[$f[0]] = fn ($e) => $e->data[$field] ?? '';
        }
        if (! empty($d['building'])) {
            $columns['Building'] = fn ($e) => $e->building?->title;
        }
        $columns['Branch'] = fn ($e) => $e->branch?->name;
        if (isset($d['provider'])) {
            $columns[$d['provider']] = 'provider';
        }
        if (isset($d['person'])) {
            $columns[$d['person']] = fn ($e) => $e->responsible?->name;
        }
        if (isset($d['amount'])) {
            $columns[$d['amount']] = fn ($e) => $e->amount === null ? '' : number_format((float) $e->amount, 2);
        }

        return $columns + ['Status' => 'status', 'Notes' => 'notes'];
    }
}
