<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Turns the rows read from a monday.com export into tasks, once the person importing has matched the people. */
class MondayTaskImporter
{
    public function __construct(private NotificationDispatcher $notifications, private AuditService $audit)
    {
    }

    /**
     * Everyone named in the file, with the staff member they most likely are.
     *
     * @param  Collection<int, User>  $assignable
     * @return list<array{name: string, count: int, user_id: ?int}>
     */
    public function people(array $tasks, Collection $assignable): array
    {
        return collect($tasks)->countBy('person')
            ->map(fn (int $count, $name) => ['name' => (string) $name, 'count' => $count, 'user_id' => $this->match((string) $name, $assignable)])
            ->sortBy([['name', 'asc']])->values()->all();
    }

    /**
     * @param  array<int, string|int|null>  $people  position in people() => user id, "none" (unassigned) or "skip"
     * @param  array{groups: ?array, completed: bool, subitems: bool, activity_id: ?int, allow_unassigned: bool}  $options
     * @return array{created: int, duplicates: int, skipped: int}
     */
    public function import(User $importer, array $tasks, array $people, Collection $assignable, array $options): array
    {
        $names = array_column($this->people($tasks, $assignable), 'name');
        $assignees = [];
        foreach ($names as $i => $name) {
            $choice = $people[$i] ?? 'skip';
            $assignees[$name] = match (true) {
                $choice === 'none' && $options['allow_unassigned'] => null,
                is_numeric($choice) && $assignable->contains('id', (int) $choice) => (int) $choice,
                default => 'skip',
            };
        }

        $existing = Task::query()
            ->where(fn ($query) => $query->whereIn('assigned_to', array_filter($assignees, 'is_int'))
                ->when($options['allow_unassigned'], fn ($q) => $q->orWhereNull('assigned_to')))
            ->get(['id', 'title', 'assigned_to', 'due_date', 'external_ref']);
        $refs = $existing->whereNotNull('external_ref')->mapWithKeys(fn (Task $t) => [$t->assigned_to.'|'.$t->external_ref => true]);
        $titles = $existing->groupBy(fn (Task $t) => $this->key($t->assigned_to, $t->title, $t->due_date?->toDateString()));

        $result = ['created' => 0, 'duplicates' => 0, 'skipped' => 0];
        $perPerson = [];

        // One summary message per person below, instead of one notification and email per task.
        $save = function () use ($tasks, $assignees, $options, $importer, $refs, $titles, &$result, &$perPerson) {
            foreach ($tasks as $row) {
                $assignee = $assignees[$row['person']] ?? null;
                if ($assignee === 'skip'
                    || ($options['groups'] !== null && ! in_array(self::groupKey($row), $options['groups'], true))
                    || (! $options['completed'] && $row['status'] === 'completed')
                    || (! $options['subitems'] && $row['parent'] !== null)) {
                    $result['skipped']++;
                    continue;
                }

                $sameTitle = $titles->get($this->key($assignee, $row['title'], $row['due_date']), collect());
                if (($row['ref'] && $refs->has($assignee.'|'.$row['ref']))
                    || $sameTitle->contains(fn (Task $t) => ! $row['ref'] || ! $t->external_ref)) {
                    $result['duplicates']++;
                    continue;
                }

                Task::create([
                    'activity_id' => $options['activity_id'],
                    'title' => $row['title'],
                    'description' => $this->description($row),
                    'assigned_to' => $assignee,
                    'created_by' => $importer->id,
                    'start_date' => $row['start_date'],
                    'start_time' => $row['start_time'],
                    'due_date' => $row['due_date'],
                    'due_time' => $row['due_time'],
                    'priority' => $row['priority'],
                    'status' => $row['status'],
                    'progress_percent' => $row['status'] === 'completed' ? 100 : 0,
                    'completed_at' => $row['status'] === 'completed' ? $this->completedAt($row) : null,
                    'external_ref' => $row['ref'],
                ]);
                $result['created']++;
                if ($assignee && $assignee !== $importer->id && $row['status'] !== 'completed') {
                    $perPerson[$assignee] = ($perPerson[$assignee] ?? 0) + 1;
                }
            }
        };
        DB::transaction(fn () => Task::withoutEvents($save));

        if ($result['created'] > 0) {
            $this->audit->log('Planning & Delivery', 'imported', null, [], ['source' => 'monday.com', 'board' => $tasks[0]['board'] ?? null] + $result);
        }
        foreach (User::whereIn('id', array_keys($perPerson))->get() as $user) {
            $count = $perPerson[$user->id];
            $this->notifications->notify($user, 'task', 'New tasks assigned',
                $importer->name.' imported '.$count.' '.Str::plural('task', $count).' for you from monday.com.',
                $options['activity_id'] ? '/admin/tasks' : '/staff/tasks');
        }

        return $result;
    }

    public static function groupKey(array $row): string
    {
        return $row['board'].' · '.$row['group'];
    }

    /** The staff member a monday.com name (or the first of several) belongs to, when there is exactly one. */
    private function match(string $person, Collection $assignable): ?int
    {
        foreach (array_filter(array_map('trim', preg_split('/[,;]/', $person))) as $name) {
            $byEmail = $assignable->first(fn (User $u) => $u->email && mb_strtolower($u->email) === mb_strtolower($name));
            if ($byEmail) {
                return (int) $byEmail->id;
            }

            // "Nakato Jane" and "Jane Mary Nakato" are the same person; a single name alone is not enough.
            $words = $this->words($name);
            $found = $assignable->filter(function (User $user) use ($words) {
                $other = $this->words($user->name);
                $shared = count(array_intersect($words, $other));

                return $words === $other || ($shared >= 2 && $shared === min(count($words), count($other)));
            });
            if ($found->count() === 1) {
                return (int) $found->first()->id;
            }
        }

        return null;
    }

    private function words(string $name): array
    {
        $words = array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY)));
        sort($words);

        return $words;
    }

    private function key(?int $assignee, string $title, ?string $due): string
    {
        return $assignee.'|'.mb_strtolower(trim($title)).'|'.$due;
    }

    private function description(array $row): string
    {
        $people = preg_split('/[,;]/', $row['person'], -1, PREG_SPLIT_NO_EMPTY);

        return Str::limit(implode("\n", array_filter([
            $row['full_title'],
            $row['notes'],
            'From monday.com: '.self::groupKey($row)
                .($row['raw_status'] !== '' ? ' · '.$row['raw_status'] : '')
                .(count($people) > 1 ? ' · People: '.$row['person'] : ''),
        ])), 4990);
    }

    /** When it was finished: the completion date in the file, else its due or start date, never later than now. */
    private function completedAt(array $row): Carbon
    {
        $at = $row['done_at']
            ?? ($row['due_date'] ? $row['due_date'].' '.($row['due_time'] ?? '12:00') : null)
            ?? ($row['start_date'] ? $row['start_date'].' 12:00' : null);

        return $at ? Carbon::parse($at)->min(now()) : now();
    }
}
