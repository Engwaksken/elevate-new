<?php
namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeaveService
{
    /** Days in the range that count against leave: the working week HR set, minus public holidays. */
    public function workingDays(string $start, string $end): float
    {
        $settings = app(LeaveSettings::class);
        $weekdays = array_flip($settings->workingWeekdays());
        $holidays = $settings->holidayMap();

        $count = 0;
        foreach (CarbonPeriod::create($start,$end) as $date) {
            if (isset($weekdays[$date->isoWeekday()]) && ! isset($holidays[$date->toDateString()])) {
                $count++;
            }
        }
        return (float)$count;
    }

    /** Active leave types this person can request: gender-specific types only show for that gender. */
    public function availableTypes(?Employee $employee): Collection
    {
        $types = LeaveType::where('is_active', true)->orderBy('name')->get();

        return $employee ? $types->filter(fn (LeaveType $type) => $type->allows($employee->gender()))->values() : $types;
    }

    /** Tells staff without a recorded gender why some leave types are missing; null when nothing is hidden for that reason. */
    public function genderNotice(Employee $employee): ?string
    {
        if ($employee->gender()) {
            return null;
        }
        $names = LeaveType::where('is_active', true)->whereNotNull('gender')->orderBy('name')->pluck('name');

        return $names->isEmpty() ? null : 'Your gender is not recorded, so '.$names->join(', ', ' and ').' cannot be requested yet. Add it in My Profile or ask HR.';
    }

    /** Figures for the cards at the top of My Leave, on the website and in the app. */
    public function yearStats(Employee $employee, Collection $leaveTypes, Collection $balances, int $year): array
    {
        $thisYear=$employee->leaveRequests()->whereYear('start_date',$year)->get(['id','status','start_date','days_requested']);
        $approved=$thisYear->where('status','hr_approved');
        $pending=$employee->leaveRequests()->whereIn('status',['pending','submitted','supervisor_approved'])->get(['id','days_requested']);

        // Annual leave is the balance people ask about; otherwise the first type with a limit.
        $limited=$leaveTypes->filter(fn($type)=>($balances[$type->id] ?? null)!==null);
        $main=$limited->first(fn($type)=>str_contains(strtolower($type->name),'annual')) ?? $limited->first();

        return [
            'main'=>$main,
            'left'=>$main ? (float)$balances[$main->id] : null,
            'pending'=>$pending->count(),
            'pending_days'=>(float)$pending->sum('days_requested'),
            'approved'=>$approved->count(),
            'days'=>(float)$approved->sum('days_requested'),
            'started_days'=>(float)$approved->filter(fn($l)=>$l->start_date->lte(today()))->sum('days_requested'),
            'rejected'=>$thisYear->where('status','rejected')->count(),
            'next'=>$employee->leaveRequests()->with('leaveType')->where('status','hr_approved')
                ->whereDate('end_date','>=',today())->orderBy('start_date')->first(),
        ];
    }

    /**
     * Days left for one type this year: the HR balance when one is set up,
     * otherwise the type's default allowance minus approved and pending days.
     * Null means the type has no limit.
     */
    public function remaining(Employee $employee, LeaveType $type, int $year, ?int $ignoreRequestId = null): ?float
    {
        $balance = LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', (string) $year)->first();
        if ($balance) {
            return (float) $balance->remaining;
        }
        if ($type->default_days === null) {
            return null;
        }
        $taken = (float) $employee->leaveRequests()
            ->where('leave_type_id', $type->id)
            ->whereYear('start_date', $year)
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->when($ignoreRequestId, fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->sum('days_requested');

        return max(0, (float) $type->default_days - $taken);
    }

    /**
     * The rules from Leave Settings that apply when staff request leave:
     * at least one working day, the notice period, and (when switched on)
     * no more days than they have left.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function assertRequestAllowed(Employee $employee, array $data, ?int $ignoreRequestId = null): void
    {
        $settings = app(LeaveSettings::class);
        $type = LeaveType::findOrFail($data['leave_type_id']);
        $days = (float) $data['days_requested'];

        if (! $type->allows($employee->gender())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['leave_type_id' => $employee->gender()
                ? "{$type->name} is for {$type->gender} staff only."
                : "{$type->name} is for {$type->gender} staff only and your gender is not recorded. Add it in My Profile or ask HR."]);
        }

        if ($days <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_date' => 'The leave must include at least one working day (weekends and public holidays are not counted).']);
        }

        $notice = $settings->minNoticeDays();
        if ($notice > 0 && ! in_array($type->id, $settings->noticeExemptTypeIds(), true)
            && \Carbon\Carbon::parse($data['start_date'])->startOfDay()->lt(now()->startOfDay()->addDays($notice))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['start_date' => "{$type->name} must be requested at least {$notice} day".($notice === 1 ? '' : 's').' in advance.']);
        }

        // A meeting that locks the person's calendar keeps them from taking leave over it,
        // except leave that needs no notice (sickness, emergencies).
        $urgent = in_array($type->id, $settings->noticeExemptTypeIds(), true) || preg_match('/sick|compassion|bereave|emergenc|medical/i', $type->name.' '.$type->code);
        if ($employee->user_id && ! $urgent) {
            \App\Models\StaffMeeting::assertFree((int) $employee->user_id, \Carbon\Carbon::parse($data['start_date'])->startOfDay(), \Carbon\Carbon::parse($data['end_date'])->endOfDay(), 'start_date');
        }

        if ($settings->blockOverBalance()) {
            $left = $this->remaining($employee, $type, (int) \Carbon\Carbon::parse($data['start_date'])->year, $ignoreRequestId);
            if ($left !== null && $days > $left) {
                $fmt = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
                throw \Illuminate\Validation\ValidationException::withMessages(['end_date' => "This request is {$fmt($days)} working day".($days == 1 ? '' : 's')." but you have {$fmt($left)} day".($left == 1 ? '' : 's')." of {$type->name} left."]);
            }
        }
    }

    /** Keep a balance's remaining days in step with its parts. */
    public function recalculate(LeaveBalance $balance): LeaveBalance
    {
        $balance->remaining = (float) $balance->opening_balance + (float) $balance->accrued + (float) $balance->adjustments - (float) $balance->used;
        $balance->save();

        return $balance;
    }

    /**
     * Create the year's balances for every current employee and every active
     * leave type with an allowance. Existing balances are left alone. Days
     * already approved that year count as used. Gender-specific types are set
     * up only for staff recorded with that gender; unused Annual Leave from the
     * year before carries over up to the limit in Leave Settings.
     *
     * @return array{created:int, skipped:int}
     */
    public function setUpBalances(int $year): array
    {
        $types = LeaveType::where('is_active', true)->whereNotNull('default_days')->get();
        $employees = Employee::where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'exited'))->with('user.profile')->get(['id', 'user_id']);
        $carryMax = app(LeaveSettings::class)->carryOverMax();
        $created = $skipped = 0;

        $existing = LeaveBalance::where('year', (string) $year)->get(['employee_id', 'leave_type_id'])
            ->map(fn ($b) => $b->employee_id.':'.$b->leave_type_id)->flip();
        $used = LeaveRequest::where('status', LeaveRequest::STATUS_HR_APPROVED)
            ->whereYear('start_date', $year)
            ->selectRaw('employee_id, leave_type_id, sum(days_requested) as days')
            ->groupBy('employee_id', 'leave_type_id')->get()
            ->mapWithKeys(fn ($r) => [$r->employee_id.':'.$r->leave_type_id => (float) $r->days]);
        $previous = $carryMax > 0
            ? LeaveBalance::where('year', (string) ($year - 1))->get()->mapWithKeys(fn ($b) => [$b->employee_id.':'.$b->leave_type_id => (float) $b->remaining])
            : collect();

        DB::transaction(function () use ($types, $employees, $year, $existing, $used, $previous, $carryMax, &$created, &$skipped) {
            foreach ($employees as $employee) {
                foreach ($types as $type) {
                    if (! $type->allows($employee->gender())) {
                        continue;
                    }
                    $key = $employee->id.':'.$type->id;
                    if ($existing->has($key)) {
                        $skipped++;
                        continue;
                    }
                    $carry = strtoupper((string) $type->code) === 'ANNUAL' ? min($carryMax, max(0, (float) ($previous[$key] ?? 0))) : 0;
                    $this->recalculate(new LeaveBalance([
                        'employee_id' => $employee->id,
                        'leave_type_id' => $type->id,
                        'year' => (string) $year,
                        'opening_balance' => (float) $type->default_days,
                        'accrued' => 0,
                        'adjustments' => $carry,
                        'used' => (float) ($used[$key] ?? 0),
                    ]));
                    $created++;
                }
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function approveFinal(LeaveRequest $request): LeaveRequest
    {
        $balance = LeaveBalance::where('employee_id',$request->employee_id)
            ->where('leave_type_id',$request->leave_type_id)
            ->where('year',$request->start_date->format('Y'))
            ->first();

        if ($balance && (float)$balance->remaining < (float)$request->days_requested) {
            throw new \RuntimeException('Insufficient leave balance.');
        }

        $request->update([
            'status'=>'hr_approved',
            'hr_approved_by'=>auth()->id(),
            'hr_approved_at'=>now(),
        ]);

        if ($balance) {
            $used = (float)$balance->used + (float)$request->days_requested;
            $remaining = (float)$balance->opening_balance + (float)$balance->accrued + (float)$balance->adjustments - $used;
            $balance->update(['used'=>$used,'remaining'=>$remaining]);
        }

        return $request->fresh();
    }

    /** Cancel an approved request and give its days back to the balance. */
    public function cancelApproved(LeaveRequest $request, ?string $notes = null): LeaveRequest
    {
        $balance = LeaveBalance::where('employee_id',$request->employee_id)
            ->where('leave_type_id',$request->leave_type_id)
            ->where('year',$request->start_date->format('Y'))
            ->first();

        $request->update([
            'status'=>'cancelled',
            'decision_notes'=>$notes ?: $request->decision_notes,
        ]);

        if ($balance) {
            $used = max(0, (float)$balance->used - (float)$request->days_requested);
            $remaining = (float)$balance->opening_balance + (float)$balance->accrued + (float)$balance->adjustments - $used;
            $balance->update(['used'=>$used,'remaining'=>$remaining]);
        }

        return $request->fresh();
    }
}
