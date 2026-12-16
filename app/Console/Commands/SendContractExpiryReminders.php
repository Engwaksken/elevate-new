<?php

namespace App\Console\Commands;

use App\Models\EmploymentContract;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationDispatcher;
use Illuminate\Console\Command;

class SendContractExpiryReminders extends Command
{
    protected $signature = 'hr:send-contract-expiry-reminders';
    protected $description = 'Notify HR three months before active employment contracts expire';

    public function handle(NotificationDispatcher $notifications): int
    {
        $contracts = EmploymentContract::with('employee.user')
            ->where('status', 'active')->whereDate('end_date', today()->addMonths(3))->get();
        $recipients = User::whereHas('roles', fn ($q) => $q->whereIn('slug', ['hr', 'administrator', 'super-administrator', 'super-admin']))->get();

        foreach ($contracts as $contract) {
            foreach ($recipients as $recipient) {
                $alreadySent = UserNotification::where('user_id', $recipient->id)
                    ->where('type', 'contract_expiry')->where('data->contract_id', $contract->id)->exists();
                if ($alreadySent) continue;

                $employee = $contract->employee;
                $name = $employee?->user?->name ?? 'A staff member';
                $url = $employee ? route('admin.hr.employees.show', $employee) : route('admin.hr.dashboard');
                $notifications->notify($recipient, 'contract_expiry', 'Contract review due',
                    "{$name}'s employment contract expires on ".$contract->end_date->format('d M Y').'. Please review it and arrange renewal if appropriate.',
                    $url, ['contract_id' => $contract->id, 'employee_id' => $employee?->id, 'for_role' => 'HR']);
            }
        }

        $this->info("Checked {$contracts->count()} contract(s) due for review.");
        return self::SUCCESS;
    }
}
