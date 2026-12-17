<?php

namespace App\Console\Commands;

use App\Models\AdministrationEntry;
use App\Models\OperationsRecord;
use App\Models\User;
use App\Services\LeaveSettings;
use App\Services\NotificationDispatcher;
use App\Support\AdministrationAccess;
use App\Support\OperationsAccess;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reminds owners before the due date, then escalates overdue records step by step: department lead,
 * module lead, COO. Each step is sent once and written to the record's history.
 */
class SendOperationsReminders extends Command
{
    protected $signature = 'operations:send-reminders';
    protected $description = 'Remind owners of operations records coming due and escalate the overdue ones';

    public function handle(NotificationDispatcher $notifications, LeaveSettings $calendar): int
    {
        if (! Schema::hasTable('operations_records')) {
            return self::SUCCESS;
        }
        $weekdays = $calendar->workingWeekdays();
        $holidays = $calendar->publicHolidays()->pluck('date')->flip();
        // Working days after $a, up to and including $b.
        $working = function (CarbonInterface $a, CarbonInterface $b) use ($weekdays, $holidays): int {
            $days = 0;
            for ($d = $a->copy()->addDay(); $d->lte($b); $d = $d->copy()->addDay()) {
                $days += in_array($d->dayOfWeekIso, $weekdays, true) && ! isset($holidays[$d->toDateString()]) ? 1 : 0;
            }

            return $days;
        };

        $sent = 0;
        OperationsRecord::open()->with(['owner', 'department'])->whereDate('due_date', '<=', today()->addDays(21))->chunkById(200, function ($records) use ($working, $notifications, &$sent) {
            foreach ($records as $record) {
                $leads = OperationsAccess::withRoles(config("operations.module_leads.{$record->kind}") ?? config('operations.module_leads.default'))->modelKeys();
                $head = $record->department?->head_user_id ? [$record->department->head_user_id] : $leads;

                if ($record->due_date->gte(today())) {
                    if ($record->reminded_at || $working(today(), $record->due_date) > config('operations.remind_before')) {
                        continue;
                    }
                    $record->update(['reminded_at' => now()]);
                    // Without an owner yet, whoever should assign it is reminded.
                    [$ids, $step, $title] = [$record->owner_user_id ? [$record->owner_user_id] : $head, 'Reminder sent', 'Due '.$record->due_date->format('D d M')];
                } else {
                    $late = $working($record->due_date, today());
                    $level = match (true) {
                        $late >= config('operations.escalate_to_coo_after') => 3,
                        $late >= config('operations.escalate_to_module_lead_after') => 2,
                        default => 1,
                    };
                    if ($level <= $record->escalation_level) {
                        continue;
                    }
                    $record->update(['escalation_level' => $level]);
                    $ids = array_merge([$record->owner_user_id], $head, $level >= 2 ? $leads : [], $level >= 3 ? OperationsAccess::withRoles(config('operations.coo_roles'))->modelKeys() : []);
                    [$step, $title] = [[1 => 'Overdue: lead told', 2 => 'Escalated to the module lead', 3 => 'Escalated to the COO'][$level], 'Overdue'];
                }

                $people = User::whereIn('id', array_unique(array_filter($ids)))->where('status', 'active')->get();
                $notifications->notifyMany($people, 'operations_record', Str::limit("{$title}: {$record->reference} {$record->title}", 180),
                    ($record->owner ? "Owner: {$record->owner->name}. " : 'No owner yet. ').'Due '.$record->due_date->format('d M Y').'.', route('admin.operations.records.show', $record, false));
                $record->log(null, $step, $people->isEmpty() ? 'Nobody to tell: no active person holds this role.' : $people->pluck('name')->join(', '));
                $sent++;
            }
        });
        $sent += $this->administration($notifications);
        $this->info("{$sent} record(s) reminded or escalated.");

        return self::SUCCESS;
    }

    /** Bills, leases, licences and services in the administration registers: one reminder before the due date. */
    private function administration(NotificationDispatcher $notifications): int
    {
        if (! AdministrationAccess::ready()) {
            return 0;
        }
        $sent = 0;
        $managers = OperationsAccess::withRoles(config('operations.module_leads.default'));
        AdministrationEntry::open()->with('responsible')->whereNull('reminded_at')->whereDate('due_date', '<=', today()->addDays(config('administration.remind_days')))
            ->chunkById(200, function ($entries) use ($notifications, $managers, &$sent) {
                foreach ($entries as $entry) {
                    $definition = $entry->definition();
                    $responsible = $entry->responsible?->isActive() ? $entry->responsible : null;
                    // Without somebody who can open it, the operations lead is told.
                    $people = $responsible && AdministrationAccess::opens($responsible, $entry->register) ? collect([$responsible]) : $managers;
                    $day = $entry->due_date->format('d M Y');
                    $notifications->notifyMany($people, 'administration_due', Str::limit("{$definition['due']} {$day}: {$entry->title}", 180), $definition['label'].($entry->responsible ? ". {$definition['person']}: {$entry->responsible->name}." : '.'), route('admin.administration.registers.show', $entry, false));
                    $entry->update(['reminded_at' => now()]);
                    $sent++;
                }
            });

        return $sent;
    }
}
