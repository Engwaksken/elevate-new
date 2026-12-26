<?php

namespace App\Services;

use App\Mail\SystemMail;
use App\Models\GreetingMessage;
use App\Models\User;
use App\Support\NotificationPreferences;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends birthday, public holiday and special-day messages in the app (with push)
 * and, where the message says so, by email. Each person gets a message once per
 * occasion, so the command may run many times a day.
 */
class GreetingService
{
    /** Groups that never overlap; "everyone" is all of them. */
    private const GROUPS = ['staff', 'members', 'applicants', 'partners'];

    public function __construct(private readonly LeaveSettings $holidays, private readonly UserNotificationService $inApp)
    {
    }

    /** Send what is due on this date, to at most $limit people. Returns how many were sent. */
    public function sendDue(CarbonInterface $date, int $limit = 200): int
    {
        $sent = 0;
        $holiday = $this->holidays->holidayMap()[$date->toDateString()] ?? null;

        foreach (self::GROUPS as $group) {
            if ($message = $this->messageFor('birthday', $group)) {
                $people = $this->bornOn($this->audienceQuery($group), $date);
                $sent += $this->sendTo($people, $message, 'birthday', 'Birthday', $date, $limit - $sent);
            }
            if ($holiday && $message = $this->messageFor('holiday', $group, $holiday)) {
                $sent += $this->sendTo($this->audienceQuery($group), $message, 'holiday', $holiday, $date, $limit - $sent, $holiday);
            }
        }

        foreach (GreetingMessage::where('kind', 'special')->where('is_active', true)->whereDate('send_on', $date->toDateString())->orderBy('id')->get() as $message) {
            $sent += $this->sendTo($this->audienceQuery($message->audience), $message, 'message:'.$message->id, $message->title, $date, $limit - $sent);
        }

        return $sent;
    }

    /**
     * The message a group gets: one for this holiday before the general one, then one for
     * the group before "everyone". If that message is switched off, nothing is sent.
     */
    public function messageFor(string $kind, string $group, ?string $holiday = null): ?GreetingMessage
    {
        $same = fn (GreetingMessage $m) => $holiday !== null && mb_strtolower(trim((string) $m->holiday)) === mb_strtolower(trim($holiday));

        $message = GreetingMessage::where('kind', $kind)->whereIn('audience', [$group, 'everyone'])->get()
            ->filter(fn ($m) => blank($m->holiday) || $same($m))
            ->sortByDesc(fn ($m) => (filled($m->holiday) ? 2 : 0) + ($m->audience === $group ? 1 : 0))
            ->first();

        return $message?->is_active ? $message : null;
    }

    /** Active accounts in a group. Staff who have left are excluded even if their account is still open. */
    public function audienceQuery(string $audience): Builder
    {
        // Applied for a course but never enrolled on one.
        $applicant = fn ($q) => $q->whereExists(fn ($a) => $a->selectRaw('1')->from('course_applications')
            ->whereColumn('course_applications.user_id', 'users.id')->where('course_applications.status', '!=', 'draft'))
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('enrolments')->whereColumn('enrolments.user_id', 'users.id'));

        $query = User::query()->where('users.status', 'active')
            ->where(fn ($q) => $q->where('user_type', '!=', 'staff')->orWhereDoesntHave('employee', fn ($e) => $e->where('status', 'exited')));

        return match ($audience) {
            'staff' => $query->where('user_type', 'staff'),
            'members' => $query->where('user_type', 'participant')->whereNot($applicant),
            'applicants' => $query->where('user_type', 'participant')->where($applicant),
            'partners' => $query->whereIn('user_type', ['mentor', 'employer']),
            default => $query,
        };
    }

    /** People born on 29 February are greeted on the 28th when the year has no 29th. */
    private function bornOn(Builder $query, CarbonInterface $date): Builder
    {
        $leapDayToo = $date->month === 2 && $date->day === 28 && ! $date->isLeapYear();

        return $query->whereHas('profile', fn ($p) => $p->whereMonth('date_of_birth', $date->month)
            ->where(fn ($d) => $d->whereDay('date_of_birth', $date->day)->when($leapDayToo, fn ($w) => $w->orWhereDay('date_of_birth', 29))));
    }

    private function sendTo(Builder $people, GreetingMessage $message, string $occasion, string $label, CarbonInterface $date, int $limit, ?string $holiday = null): int
    {
        if ($limit < 1) {
            return 0;
        }

        $sent = 0;
        $people->with('profile')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('greeting_sends')
            ->whereColumn('greeting_sends.user_id', 'users.id')->where('occasion', $occasion)->where('sent_for', $date->toDateString()));

        foreach ($people->lazyById(200) as $person) {
            if (! NotificationPreferences::allows($person, 'greeting_'.$message->kind)) {
                continue;
            }

            // Recorded before sending: a crash or a second run never greets someone twice.
            $claimed = DB::table('greeting_sends')->insertOrIgnore([
                'user_id' => $person->id, 'greeting_message_id' => $message->id, 'occasion' => $occasion,
                'label' => $label, 'sent_for' => $date->toDateString(), 'created_at' => now(),
            ]);
            if (! $claimed) {
                continue;
            }

            $this->deliver($person, $message, $holiday);
            if (++$sent >= $limit) {
                break;
            }
        }

        return $sent;
    }

    public function deliver(User $person, GreetingMessage $message, ?string $holiday = null, string $prefix = ''): void
    {
        $text = $message->renderFor($person, $holiday);
        $title = $prefix.$text['title'];

        rescue(fn () => $this->inApp->send($person, 'greeting_'.$message->kind, $title, $text['body']));

        if ($message->send_email && filled($person->email)) {
            rescue(fn () => Mail::to($person->email)->send(new SystemMail(
                subjectLine: $title,
                heading: $title,
                lines: array_values(array_filter(array_map('trim', preg_split('/\R/', $text['body'])))),
                greeting: 'Hello '.strtok(trim((string) $person->name), ' '),
                footer: 'You can turn these messages off in your profile, under notification preferences.',
            )));
        }
    }

    /**
     * Staff birthdays in the next days, by day and month only: never the year or an age.
     *
     * @return Collection<int, array{name: string, date: CarbonInterface}>
     */
    public function upcomingStaffBirthdays(int $days = 30): Collection
    {
        $today = today();

        return $this->audienceQuery('staff')->whereHas('profile', fn ($p) => $p->whereNotNull('date_of_birth'))->with('profile')->get()
            ->map(function (User $person) use ($today) {
                $born = $person->profile->date_of_birth;
                $in = fn (int $year) => $today->copy()->setDate($year, $born->month, min($born->day, $today->copy()->setDate($year, $born->month, 1)->daysInMonth));
                $next = $in($today->year);

                return ['name' => $person->name, 'date' => $next->lt($today) ? $in($today->year + 1) : $next];
            })
            ->filter(fn ($row) => $row['date']->lte($today->copy()->addDays($days)))
            ->sortBy(fn ($row) => $row['date']->toDateString().$row['name'])->values();
    }
}
