<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use App\Services\LeaveSettings;
use App\Support\LeaveApprovalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * HR > Leave > Settings: leave types, the working week, public holidays,
 * request rules and each employee's yearly balances. HR and administrators only.
 */
class LeaveSettingsController extends Controller
{
    public const TABS = ['types', 'rules', 'holidays', 'balances'];

    public function __construct(private LeaveSettings $settings)
    {
    }

    public function index(Request $request): View
    {
        $this->authoriseHr($request);

        $tab = in_array($request->get('tab'), self::TABS, true) ? $request->get('tab') : 'types';
        $year = (int) $request->integer('year', (int) now()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) now()->year;
        $search = trim((string) $request->get('search'));

        $types = LeaveType::orderByDesc('is_active')->orderBy('name')->get();
        $requestCounts = LeaveRequest::selectRaw('leave_type_id, count(*) as total')->groupBy('leave_type_id')->pluck('total', 'leave_type_id');

        $balances = LeaveBalance::with(['employee.user.profile', 'leaveType'])
            ->where('year', (string) $year)
            ->when($request->filled('type'), fn ($q) => $q->where('leave_type_id', $request->integer('type')))
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('employee_number', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->get()
            // Unused balances of a type the person cannot take (e.g. set up before their gender was recorded).
            ->reject(fn ($b) => (float) $b->used === 0.0 && $b->leaveType?->excludes($b->employee?->gender()))
            ->sortBy(fn ($b) => mb_strtolower(($b->employee?->user?->name ?? '').' '.($b->leaveType?->name ?? '')))
            ->values();

        return view('admin.hr.leave.settings', [
            'tab' => $tab,
            'year' => $year,
            'search' => $search,
            'types' => $types,
            'requestCounts' => $requestCounts,
            'workingWeekdays' => $this->settings->workingWeekdays(),
            'carryOverMax' => $this->settings->carryOverMax(),
            'blockOverBalance' => $this->settings->blockOverBalance(),
            'minNoticeDays' => $this->settings->minNoticeDays(),
            'noticeExempt' => $this->settings->noticeExemptTypeIds(),
            'holidays' => $this->settings->publicHolidays()->filter(fn ($h) => str_starts_with($h['date'], $year.'-'))->values(),
            'holidayYears' => $this->settings->publicHolidays()->map(fn ($h) => (int) substr($h['date'], 0, 4))->unique()->sort()->values(),
            'balances' => $balances,
            'employeesWithoutBalances' => Employee::where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'exited'))
                ->whereDoesntHave('leaveBalances', fn ($q) => $q->where('year', (string) $year))->count(),
        ]);
    }

    /* --------------------------------------------------------------- leave types */

    public function storeType(Request $request): RedirectResponse
    {
        $this->authoriseHr($request);
        LeaveType::create($this->validatedType($request));

        return $this->back('types', 'Leave type added.');
    }

    public function updateType(Request $request, LeaveType $type): RedirectResponse
    {
        $this->authoriseHr($request);
        $type->update($this->validatedType($request, $type));

        return $this->back('types', 'Leave type updated.');
    }

    public function destroyType(Request $request, LeaveType $type): RedirectResponse
    {
        $this->authoriseHr($request);

        if (LeaveRequest::where('leave_type_id', $type->id)->exists()) {
            $type->update(['is_active' => false]);

            return $this->back('types', "{$type->name} has leave requests, so it was switched off instead of deleted. Staff can no longer choose it.");
        }

        $type->delete();

        return $this->back('types', 'Leave type deleted.');
    }

    private function validatedType(Request $request, ?LeaveType $type = null): array
    {
        $request->merge(['code' => Str::upper(Str::slug((string) ($request->input('code') ?: $request->input('name')), '_'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('leave_types', 'name')->ignore($type?->id)],
            'code' => ['required', 'string', 'max:40', Rule::unique('leave_types', 'code')->ignore($type?->id)],
            'default_days' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'gender' => ['nullable', Rule::in(array_keys(LeaveType::GENDERS))],
            'requires_attachment' => ['nullable', 'boolean'],
            'is_paid' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], [], ['default_days' => 'days per year']);

        return [
            'name' => trim($data['name']),
            'code' => $data['code'],
            'default_days' => $data['default_days'] ?? null,
            'gender' => $data['gender'] ?? null,
            'requires_attachment' => $request->boolean('requires_attachment'),
            'is_paid' => $request->boolean('is_paid'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /* --------------------------------------------------------------------- rules */

    public function updateRules(Request $request): RedirectResponse
    {
        $this->authoriseHr($request);

        $data = $request->validate([
            'working_weekdays' => ['required', 'array', 'min:1'],
            'working_weekdays.*' => ['integer', 'between:1,7'],
            'carry_over_max' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'min_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notice_exempt_types' => ['nullable', 'array'],
            'notice_exempt_types.*' => ['integer', 'exists:leave_types,id'],
            'block_over_balance' => ['nullable', 'boolean'],
        ], ['working_weekdays.required' => 'Choose at least one working day.'], [
            'carry_over_max' => 'carry-over limit', 'min_notice_days' => 'notice period',
        ]);

        $this->settings->saveRules($data + ['block_over_balance' => $request->boolean('block_over_balance')]);

        return $this->back('rules', 'Leave rules saved.');
    }

    /* ----------------------------------------------------------- public holidays */

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->authoriseHr($request);
        $data = $request->validate([
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $this->settings->addHoliday($data['date'], trim($data['name']));

        return $this->back('holidays', 'Public holiday saved.', ['year' => substr($data['date'], 0, 4)]);
    }

    public function destroyHoliday(Request $request, string $date): RedirectResponse
    {
        $this->authoriseHr($request);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);

        $this->settings->removeHoliday($date);

        return $this->back('holidays', 'Public holiday removed.', ['year' => substr($date, 0, 4)]);
    }

    public function copyHolidays(Request $request): RedirectResponse
    {
        $this->authoriseHr($request);
        $data = $request->validate([
            'from_year' => ['required', 'integer', 'between:2000,2100'],
            'to_year' => ['required', 'integer', 'between:2000,2100', 'different:from_year'],
        ]);

        $added = $this->settings->copyHolidays((int) $data['from_year'], (int) $data['to_year']);

        return $this->back('holidays', $added
            ? "Copied {$added} holiday".($added === 1 ? '' : 's')." to {$data['to_year']}. Check the dates of holidays that move each year, such as Easter and Eid."
            : "Nothing to copy: {$data['to_year']} already has those dates.", ['year' => $data['to_year']]);
    }

    /* ------------------------------------------------------------------ balances */

    public function setUpBalances(Request $request, LeaveService $service): RedirectResponse
    {
        $this->authoriseHr($request);
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100']]);

        $result = $service->setUpBalances((int) $data['year']);

        return $this->back('balances', $result['created']
            ? "Set up {$result['created']} balance".($result['created'] === 1 ? '' : 's')." for {$data['year']}.".($result['skipped'] ? " {$result['skipped']} already existed and were left as they were." : '')
            : "Every current employee already has {$data['year']} balances.", ['year' => $data['year']]);
    }

    public function updateBalance(Request $request, LeaveBalance $balance, LeaveService $service): RedirectResponse
    {
        $this->authoriseHr($request);
        $data = $request->validate([
            'opening_balance' => ['required', 'numeric', 'min:0', 'max:366'],
            'accrued' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'adjustments' => ['nullable', 'numeric', 'min:-366', 'max:366'],
            'used' => ['required', 'numeric', 'min:0', 'max:366'],
        ], [], ['opening_balance' => 'allowance']);

        $balance->fill([
            'opening_balance' => $data['opening_balance'],
            'accrued' => $data['accrued'] ?? 0,
            'adjustments' => $data['adjustments'] ?? 0,
            'used' => $data['used'],
        ]);
        $service->recalculate($balance);

        return $this->back('balances', 'Balance updated for '.($balance->employee?->user?->name ?? 'the employee').'.', ['year' => $balance->year]);
    }

    public function destroyBalance(Request $request, LeaveBalance $balance): RedirectResponse
    {
        $this->authoriseHr($request);
        $year = $balance->year;
        $balance->delete();

        return $this->back('balances', 'Balance removed. The leave type\'s default allowance applies again.', ['year' => $year]);
    }

    /* ------------------------------------------------------------------- helpers */

    private function authoriseHr(Request $request): void
    {
        abort_unless(LeaveApprovalAccess::isHr($request->user()), 403, 'Only HR and administrators can manage leave settings.');
    }

    private function back(string $tab, string $message, array $query = []): RedirectResponse
    {
        return redirect()->route('admin.hr.leave-settings.index', ['tab' => $tab] + $query)->with('success', $message);
    }
}
