<?php

namespace App\Services;

use App\Models\ExitClearance;
use App\Models\StaffExit;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Keeps the person leaving (and the people helping them leave) informed
 * through the exit process, in-app and by email:
 *  - exit started: the employee, their handover contact and their supervisor;
 *  - each clearance signed off: the employee (in-app only, to avoid a flood of emails);
 *  - everything cleared: the employee;
 *  - exit completed: the employee, by email before their account is switched off.
 * Never throws: a notification problem must not stop the exit workflow.
 */
class StaffExitNotifier
{
    public const TYPE = 'staff_exit';

    public function __construct(private NotificationDispatcher $dispatcher)
    {
    }

    public function started(StaffExit $exit): void
    {
        $this->safely(function () use ($exit) {
            $exit->loadMissing(['employee.user', 'employee.supervisor', 'clearances']);
            $person = $exit->employee?->user;
            $handover = $exit->handover_user_id ? User::find($exit->handover_user_id) : null;
            $lastDay = $exit->last_working_date?->format('l j F Y') ?? 'to be confirmed';
            $areas = $exit->clearances->pluck('clearance_area')->implode(', ');
            $data = ['staff_exit_id' => $exit->id];

            if ($person) {
                $this->send($person, 'Your exit process has started',
                    "HR has started your exit process ({$this->typeLabel($exit)}). Your last working day is {$lastDay}."
                    .($areas ? " Before you leave you need clearance from: {$areas}." : '')
                    .($handover ? " Please hand over your work to {$handover->name}." : '')
                    .' You can follow your clearance progress under My HR.',
                    $this->url('staff.hr.index'), $data);
            }

            $name = $person?->name ?? 'A staff member';
            if ($handover && $handover->id !== $person?->id) {
                $this->send($handover, "Handover from {$name}",
                    "{$name} is leaving the organisation. Their last working day is {$lastDay}, and you have been named to take over their work. Please arrange the handover with them before then.",
                    null, $data);
            }

            $supervisor = $exit->employee?->supervisor;
            if ($supervisor && ! in_array($supervisor->id, [$person?->id, $handover?->id], true)) {
                $this->send($supervisor, "{$name} is leaving",
                    "HR has started the exit process for {$name}. Their last working day is {$lastDay}. Your supervisor clearance will be needed before they leave.",
                    null, $data);
            }
        });
    }

    public function cleared(StaffExit $exit, ExitClearance $clearance): void
    {
        $this->safely(function () use ($exit, $clearance) {
            $exit->loadMissing('employee.user');
            $person = $exit->employee?->user;
            if (! $person) {
                return;
            }

            $total = $exit->clearances()->count();
            $done = $exit->clearances()->where('status', 'cleared')->count();
            $data = ['staff_exit_id' => $exit->id, 'clearance_id' => $clearance->id];
            $remarks = filled($clearance->remarks) ? ' Remarks: '.\Illuminate\Support\Str::limit((string) $clearance->remarks, 160) : '';

            if ($done < $total) {
                $this->send($person, "{$clearance->clearance_area} clearance done",
                    "Your {$clearance->clearance_area} clearance has been signed off ({$done} of {$total} done).{$remarks}",
                    $this->url('staff.hr.index'), $data, false);

                return;
            }

            $this->send($person, 'All your exit clearances are done',
                "Your {$clearance->clearance_area} clearance has been signed off, so all {$total} of your exit clearances are now complete.{$remarks} HR will finalise your exit.",
                $this->url('staff.hr.index'), $data);
        });
    }

    public function completed(StaffExit $exit): void
    {
        $this->safely(function () use ($exit) {
            $exit->loadMissing('employee.user');
            $person = $exit->employee?->user;
            if (! $person) {
                return;
            }

            $lastDay = $exit->last_working_date?->format('j F Y');
            $this->send($person, 'Your exit is complete',
                'HR has completed your exit'.($lastDay ? " (last working day {$lastDay})" : '').'. '
                .'Your account has been switched off, so you will no longer be able to sign in. '
                .'Thank you for your contribution, and all the best in what comes next.',
                null, ['staff_exit_id' => $exit->id]);
        });
    }

    private function send(User $user, string $title, string $message, ?string $url, array $data, bool $email = true): void
    {
        $this->dispatcher->notify($user, self::TYPE, $title, $message, $url, $data, $email);
    }

    private function typeLabel(StaffExit $exit): string
    {
        return str_replace('_', ' ', (string) $exit->exit_type);
    }

    private function url(string $name): ?string
    {
        return Route::has($name) ? route($name) : null;
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
