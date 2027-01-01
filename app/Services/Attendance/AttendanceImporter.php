<?php

namespace App\Services\Attendance;

use App\Models\AttendanceIdentity;
use App\Models\AttendanceImport;
use App\Models\AttendanceImportRow;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Reads the clocking device's exported file in three steps: upload, match the columns, check and import. */
class AttendanceImporter
{
    public const MAX_ROWS = 20000;

    public const FIELDS = [
        'device_user_id' => 'Person number on the device', 'person_name' => 'Name (only to help matching)', 'datetime' => 'Date and time', 'date' => 'Date', 'time' => 'Time',
        'clock_in' => 'First clock-in', 'clock_out' => 'Last clock-out', 'event' => 'In or out', 'device' => 'Device or location',
    ];

    public const DATE_FORMATS = ['Y-m-d' => '2026-12-31', 'd/m/Y' => '31/12/2026', 'm/d/Y' => '12/31/2026', 'd-m-Y' => '31-12-2026', 'm-d-Y' => '12-31-2026', 'Y/m/d' => '2026/12/31', 'd.m.Y' => '31.12.2026', 'd-M-Y' => '31-Dec-2026', 'd M Y' => '31 Dec 2026'];

    private const TIME_FORMATS = ['H:i:s', 'H:i', 'G:i:s', 'G:i', 'g:i:s A', 'g:i A', 'h:i:s A', 'h:i A', 'g:i:sA', 'g:iA'];

    private const HEADINGS = [
        'device_user_id' => ['userid', 'personid', 'employeeid', 'employeeno', 'employeenumber', 'staffid', 'enrollid', 'enrollnumber', 'enno', 'acno', 'badgenumber', 'pin', 'id', 'no', 'devicenumber', 'personnumber'],
        'person_name' => ['name', 'personname', 'employeename', 'username', 'fullname', 'staffname'],
        'datetime' => ['datetime', 'timestamp', 'dateandtime', 'punchtime', 'clocktime', 'attendancetime', 'recordtime', 'checktime'],
        'date' => ['date', 'attendancedate', 'punchdate', 'workdate'], 'time' => ['time'],
        'clock_in' => ['clockin', 'firstin', 'checkin', 'timein', 'firstpunch', 'firstclockin'], 'clock_out' => ['clockout', 'lastout', 'checkout', 'timeout', 'lastpunch', 'lastclockout'],
        'event' => ['event', 'eventtype', 'punchstate', 'state', 'status', 'type', 'inout', 'direction', 'checktype', 'attendancestate'],
        'device' => ['device', 'devicename', 'location', 'terminal', 'area', 'deviceserialnumber'],
    ];

    /** The columns a timecard report is turned into. */
    private const TIMECARD = ['Person ID', 'Name', 'Date', 'Clock In', 'Clock Out'];

    public function __construct(private AuditService $audit) {}

    public function upload(UploadedFile $file, User $user): AttendanceImport
    {
        $hash = hash_file('sha256', $file->getRealPath());
        if ($same = AttendanceImport::where('sha256', $hash)->where('status', 'imported')->first()) {
            throw ValidationException::withMessages(['file' => 'This file was already imported on '.$same->committed_at?->format('d M Y H:i').'.']);
        }
        $text = $this->text((string) file_get_contents($file->getRealPath()));
        if ($text === null || count($this->lines($text)) < 2) {
            throw ValidationException::withMessages(['file' => 'This is not a readable CSV file with a heading row. Export it from the device again as CSV.']);
        }
        $import = AttendanceImport::create(['file_name' => mb_substr($file->getClientOriginalName(), -180), 'sha256' => $hash, 'path' => $file->store('attendance/imports', 'local'), 'user_id' => $user->id]);
        $this->audit->log('attendance', 'file_uploaded', $import, [], ['file' => $import->file_name]);

        return $import;
    }

    /** What the matching screen shows. Only headings, and samples of recognised columns: other columns may hold data we do not want to show. */
    public function outline(AttendanceImport $import): array
    {
        $rows = $this->rows($import);
        $header = $this->headerIndex($rows);
        $headings = $rows[$header];
        $suggested = $this->suggest($headings);
        $samples = array_slice($rows, $header + 1, 200);
        $dates = [];
        foreach (['datetime', 'date'] as $field) {
            if (isset($suggested[$field])) {
                $dates = array_filter(array_map(fn ($r) => trim((string) ($r[$suggested[$field]] ?? '')), $samples), 'strlen');
                break;
            }
        }

        return [
            'timecard' => $headings === self::TIMECARD, 'headings' => $headings, 'suggested' => $suggested, 'dates' => array_slice(array_values($dates), 0, 3), 'formats' => $this->possibleFormats($dates),
            'sample' => array_map(fn ($r) => array_map(fn ($i) => $r[$i] ?? '', $suggested), array_slice($samples, 0, 3)), 'count' => count($rows) - $header - 1,
        ];
    }

    /** Read every row with the chosen columns and keep the result for checking. Nothing counts as attendance yet. */
    public function preview(AttendanceImport $import, array $mapping, string $dateFormat, string $timezone): AttendanceImport
    {
        $mapping = array_map('intval', array_filter($mapping, fn ($v) => $v !== null && $v !== ''));
        if (! isset($mapping['device_user_id'])) {
            $this->fail('mapping', 'Choose the column with the person number.');
        }
        $timed = isset($mapping['datetime']) || (isset($mapping['date'], $mapping['time'])) || (isset($mapping['date']) && (isset($mapping['clock_in']) || isset($mapping['clock_out'])));
        if (! $timed) {
            $this->fail('mapping', 'Choose a date and time column, a date with a time, or a date with the first clock-in and last clock-out.');
        }
        if (count(array_unique($mapping)) !== count($mapping)) {
            $this->fail('mapping', 'The same column is chosen twice.');
        }
        $rows = $this->rows($import);
        $header = $this->headerIndex($rows);
        if (count($rows) - $header - 1 > self::MAX_ROWS) {
            $this->fail('mapping', 'The file has more than '.number_format(self::MAX_ROWS).' rows. Export a shorter period.');
        }

        return DB::transaction(function () use ($import, $mapping, $dateFormat, $timezone, $rows, $header) {
            $import = AttendanceImport::lockForUpdate()->findOrFail($import->id);
            if (! in_array($import->status, ['uploaded', 'preview'], true)) {
                $this->fail('mapping', 'This file is already finished.');
            }
            $import->rows()->delete();
            $seen = [];
            $parsed = [];
            foreach ($rows as $index => $cells) {
                if ($index <= $header || trim(implode('', $cells)) === '') {
                    continue;
                }
                $parsed[] = $this->parse($index + 1, $cells, $mapping, $dateFormat, $timezone);
            }
            $known = $this->known($parsed);
            foreach ($parsed as &$row) {
                if ($row['status'] !== 'ready') {
                    continue;
                }
                $keys = array_map(fn ($p) => $row['device_user_id'].'|'.$p['at'], $row['punches']);
                $new = array_filter($keys, fn ($k) => ! isset($seen[$k]) && ! isset($known[$k]));
                foreach ($keys as $k) {
                    $seen[$k] = true;
                }
                if (! $new) {
                    [$row['status'], $row['message']] = ['duplicate', 'Already recorded, or twice in this file.'];
                }
            }
            unset($row);
            foreach (array_chunk($parsed, 300) as $chunk) {
                $import->rows()->insert(array_map(fn ($r) => ['attendance_import_id' => $import->id, 'source' => json_encode($r['source'], JSON_UNESCAPED_UNICODE), 'punches' => json_encode($r['punches'])] + $r, $chunk));
            }
            $times = collect($parsed)->where('status', '!=', 'rejected')->flatMap(fn ($r) => array_column($r['punches'], 'at'));
            $import->update([
                'status' => 'preview', 'mapping' => ['columns' => $mapping, 'headings' => array_map(fn ($i) => $rows[$header][$i] ?? '', $mapping), 'date_format' => $dateFormat, 'timezone' => $timezone],
                'period_start' => $times->min() ? substr($times->min(), 0, 10) : null, 'period_end' => $times->max() ? substr($times->max(), 0, 10) : null,
            ] + $this->counts($import));

            return $import;
        });
    }

    /** Store the clock times. The database keeps one of each, so the same export can be uploaded again safely. */
    public function commit(AttendanceImport $import, User $user): AttendanceImport
    {
        $import = DB::transaction(function () use ($import, $user) {
            $import = AttendanceImport::lockForUpdate()->findOrFail($import->id);
            if ($import->status !== 'preview') {
                $this->fail('import', 'This file is not waiting to be imported.');
            }
            $identities = AttendanceIdentity::all()->groupBy('device_user_id');
            $import->rows()->where('status', 'ready')->orderBy('id')->chunkById(300, function ($rows) use ($identities) {
                self::storeTimes($rows, $identities);
            });
            $import->update(['status' => 'imported', 'committed_at' => now()]);
            $this->audit->log('attendance', 'imported', $import, [], $import->only(['file_name', 'sha256', 'rows_total', 'rows_accepted', 'rows_duplicate', 'rows_rejected', 'rows_unmatched']) + ['user_id' => $user->id]);

            return $import;
        });
        $this->deleteFile($import);

        return $import;
    }

    /**
     * A timecard report says by itself what each column and date is, so it is checked and imported in one go.
     * Other files, and timecards with nothing new in them, wait for a person.
     */
    public function importKnown(AttendanceImport $import, User $user): AttendanceImport
    {
        $outline = $this->outline($import);
        if (! $outline['timecard'] || count($outline['formats']) !== 1) {
            return $import;
        }
        $import = $this->preview($import, $outline['suggested'], $outline['formats'][0], config('app.timezone'));

        if ($import->rows_accepted) {
            $import = $this->commit($import, $user);
            $this->matchByName($user);
        }

        return $import;
    }

    /**
     * Who clocked in these files and when, by name. Straight from the files: leave and corrections are not in them.
     *
     * @param  array<int, int>  $importIds
     * @param  array<int, string>|null  $numbers  only these device numbers
     * @return Collection<int, array{number: string, name: string, employee_id: ?int, days: array<string, array>}>
     */
    public function people(array $importIds, ?array $numbers = null): Collection
    {
        $identities = AttendanceIdentity::with('employee.user:id,name')->get()->groupBy('device_user_id');
        $people = [];
        $rows = AttendanceImportRow::whereIn('attendance_import_id', $importIds)->where('status', '!=', 'rejected')->when($numbers !== null, fn ($q) => $q->whereIn('device_user_id', $numbers));
        foreach ($rows->select(['id', 'device_user_id', 'person_name', 'punches'])->lazyById(1000) as $row) {
            if (! $at = $row->punches[0]['at'] ?? null) {
                continue;
            }
            // Both times of a row belong to the day it starts on, also when the clock-out is after midnight.
            $day = substr($at, 0, 10);
            if ((int) substr($at, 11, 2) < AttendanceCalculator::NIGHT_ENDS && $row->punches[0]['direction'] !== 'in') {
                $day = CarbonImmutable::parse($day)->subDay()->toDateString(); // left after midnight
            }
            $number = (string) $row->device_user_id;
            $owner = self::owner($identities->get($number), $at);
            $key = $owner ? 'staff'.$owner : 'number'.$number;
            $people[$key] ??= ['number' => $number, 'employee_id' => $owner, 'name' => $identities->get($number)?->firstWhere('employee_id', $owner)?->employee?->user?->name ?? $row->person_name ?? 'Number '.$number, 'days' => []];
            $people[$key]['days'][$day] = [...($people[$key]['days'][$day] ?? []), ...$row->punches];
        }

        return collect($people)->map(function ($person) {
            ksort($person['days']);
            $person['days'] = array_map(function ($punches) {
                $punches = collect($punches)->unique('at')->sortBy('at')->values();
                [$read] = AttendanceCalculator::readLeaving($punches->map(fn ($p) => ['at' => CarbonImmutable::parse($p['at']), 'direction' => $p['direction']])->all());
                $punches = collect($read)->map(fn ($p) => ['at' => $p['at']->format('Y-m-d H:i:s'), 'direction' => $p['direction']]);
                $in = $punches->first(fn ($p) => $p['direction'] !== 'out')['at'] ?? null;
                $out = $punches->last(fn ($p) => $p['direction'] !== 'in')['at'] ?? null;
                $whole = $in && $out && $out > $in;

                return ['in' => $in ? substr($in, 11, 5) : null, 'out' => $out && ($whole || ! $in) ? substr($out, 11, 5) : null, 'minutes' => $whole ? (int) floor(CarbonImmutable::parse($in)->diffInMinutes($out)) : 0];
            }, $person['days']);

            return $person;
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return Collection<string, string> number => the newest name the device gave it */
    public function deviceNames(): Collection
    {
        return AttendanceImportRow::whereIn('id', AttendanceImportRow::whereNotNull('person_name')->whereNotNull('device_user_id')->groupBy('device_user_id')->selectRaw('max(id)'))->pluck('person_name', 'device_user_id');
    }

    /** Match the people on the device whose name fits one staff member. Returns how many. */
    public function matchByName(User $user): int
    {
        $free = AttendancePunch::whereNull('employee_id')->distinct()->pluck('device_user_id');
        $taken = AttendanceIdentity::whereNull('ends_on')->pluck('device_user_id');
        $people = $this->suggestPeople($this->deviceNames()->only($free->diff($taken)->all())->all(), Employee::working());
        $this->matchMany($people, $user);

        return count($people);
    }

    /** Times already stored are left as they are. */
    public static function storeTimes(iterable $rows, Collection $identities): void
    {
        $punches = [];
        foreach ($rows as $row) {
            foreach ($row->punches ?? [] as $p) {
                $punches[] = ['attendance_import_id' => $row->attendance_import_id, 'device_user_id' => $row->device_user_id, 'employee_id' => self::owner($identities->get($row->device_user_id), $p['at']), 'punched_at' => $p['at'], 'direction' => $p['direction'], 'device' => $p['device'], 'created_at' => now()];
            }
        }
        AttendancePunch::insertOrIgnore($punches);
    }

    public function discard(AttendanceImport $import): void
    {
        DB::transaction(function () use ($import) {
            $import = AttendanceImport::lockForUpdate()->findOrFail($import->id);
            if (! in_array($import->status, ['uploaded', 'preview'], true)) {
                $this->fail('import', 'An imported file cannot be dropped.');
            }
            $import->rows()->delete();
            $import->update(['status' => 'discarded']);
        });
        $this->deleteFile($import);
        $this->audit->log('attendance', 'import_discarded', $import, [], ['file' => $import->file_name]);
    }

    /**
     * Say whose number it is. Clock times already imported for it are given to that person.
     * When somebody else has the number: a first day ends their match the day before; $move takes the number and its times from them.
     */
    public function match(string $deviceUserId, int $employeeId, ?string $startsOn, User $user, bool $move = false): AttendanceIdentity
    {
        return DB::transaction(function () use ($deviceUserId, $employeeId, $startsOn, $user, $move) {
            $all = AttendanceIdentity::where('device_user_id', $deviceUserId)->lockForUpdate()->orderByDesc('id')->get();
            $current = $all->firstWhere('ends_on', null);
            $lastEnd = $all->whereNotNull('ends_on')->max('ends_on')?->toDateString();
            $after = $lastEnd ? CarbonImmutable::parse($lastEnd)->addDay()->toDateString() : null;
            $times = fn () => AttendancePunch::where('device_user_id', $deviceUserId);

            if ($current && (int) $current->employee_id === $employeeId) {
                // Theirs already: make sure it covers the times nobody has.
                $from = $startsOn ?? $after;
                $start = $current->starts_on?->toDateString();
                if ($start !== null && ($from === null || $from < $start) && ($lastEnd === null || ($from !== null && $from > $lastEnd))) {
                    $current->update(['starts_on' => $from]);
                }

                return $this->giveTimes($current, $user);
            }

            $endsOn = null;
            if ($current && $move) {
                $start = $current->starts_on?->toDateString();
                $times()->where('employee_id', $current->employee_id)->when($start, fn ($q) => $q->where('punched_at', '>=', $start.' 00:00:00'))->toBase()->update(['employee_id' => null]);
                $this->audit->log('attendance', 'number_moved', null, $current->toArray(), ['employee_id' => $employeeId]);
                $current->delete();
                $startsOn = $start;
            } elseif ($current) {
                $start = $current->starts_on?->toDateString();
                $firstFree = $times()->whereNull('employee_id')->min('punched_at');
                if ($startsOn !== null && ($start === null || $start < $startsOn)) {
                    $this->unmatch($current, CarbonImmutable::parse($startsOn)->subDay()->toDateString());
                } elseif ($startsOn === null && $start !== null && $firstFree && substr($firstFree, 0, 10) < $start) {
                    // The times nobody has are from before the present owner got the number.
                    $endsOn = CarbonImmutable::parse($start)->subDay()->toDateString();
                    $startsOn = $after;
                } else {
                    $this->fail('device_user_id', ($this->deviceNames()->get($deviceUserId) ?? 'Number '.$deviceUserId)." (number {$deviceUserId}) is already matched to ".($current->employee?->user?->name ?? 'someone').'. To match someone else, press "Match staff" and either fill in the first day it was theirs, or tick "Take it from the staff member who has it now".');
                }
            } else {
                $startsOn ??= $after;
            }
            if ($startsOn !== null && $lastEnd !== null && $startsOn <= $lastEnd) {
                $this->fail('starts_on', "Number {$deviceUserId} belonged to someone else until ".CarbonImmutable::parse($lastEnd)->format('d M Y').'. Choose a later first day.');
            }

            return $this->giveTimes(AttendanceIdentity::create(['device_user_id' => $deviceUserId, 'employee_id' => $employeeId, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'created_by' => $user->id]), $user);
        });
    }

    /** Clock times of the number that nobody has, in the days of this match, become this person's. */
    private function giveTimes(AttendanceIdentity $identity, User $user): AttendanceIdentity
    {
        Employee::whereKey($identity->employee_id)->whereNotNull('attendance_removed_at')->update(['attendance_removed_at' => null]);
        AttendancePunch::where('device_user_id', $identity->device_user_id)->whereNull('employee_id')
            ->when($identity->starts_on, fn ($q, $d) => $q->where('punched_at', '>=', $d->toDateString().' 00:00:00'))
            ->when($identity->ends_on, fn ($q, $d) => $q->where('punched_at', '<=', $d->toDateString().' 23:59:59'))
            ->toBase()->update(['employee_id' => $identity->employee_id]);
        $this->audit->log('attendance', 'number_matched', $identity, [], $identity->toArray() + ['user_id' => $user->id]);

        return $identity;
    }

    /**
     * Whose number each one probably is, going by the name in the file. The order of the names does not matter, and one side may
     * have an extra name. Only a clear answer is given: one person fits, no other number fits them, and they have no number yet.
     *
     * @param  array<int|string, string>  $names  number => name in the file
     * @return array<int|string, int> number => employee id
     */
    public function suggestPeople(array $names, Collection $employees): array
    {
        $words = fn (?string $name) => array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $name), -1, PREG_SPLIT_NO_EMPTY)));
        $taken = AttendanceIdentity::whereNull('ends_on')->pluck('employee_id')->all();
        $people = $employees->mapWithKeys(fn ($e) => [$e->id => $words($e->user?->name)]);
        $found = [];
        foreach ($names as $number => $name) {
            $file = $words($name);
            $fits = $people->filter(fn ($own) => min(count($own), count($file)) >= 2 && count(array_intersect($own, $file)) === min(count($own), count($file)));
            if ($fits->count() === 1) {
                $found[$number] = $fits->keys()->first();
            }
        }
        $times = array_count_values($found);

        return array_filter($found, fn ($id) => $times[$id] === 1 && ! in_array($id, $taken, true));
    }

    /** @param array<int|string, int|string> $people number => employee id. All of them or none. */
    public function matchMany(array $people, User $user): void
    {
        DB::transaction(function () use ($people, $user) {
            foreach ($people as $number => $employeeId) {
                $this->match((string) $number, (int) $employeeId, null, $user);
            }
        });
    }

    /** End a match (the number goes to somebody else) or, without a date, undo one made by mistake. */
    public function unmatch(AttendanceIdentity $identity, ?string $lastDay): void
    {
        DB::transaction(function () use ($identity, $lastDay) {
            $old = $identity->toArray();
            $punches = AttendancePunch::where('device_user_id', $identity->device_user_id)->where('employee_id', $identity->employee_id)
                ->when($lastDay, fn ($q) => $q->where('punched_at', '>', $lastDay.' 23:59:59'));
            $punches->toBase()->update(['employee_id' => null]);
            $lastDay ? $identity->update(['ends_on' => $lastDay]) : $identity->delete();
            $this->audit->log('attendance', $lastDay ? 'number_match_ended' : 'number_unmatched', $lastDay ? $identity : null, $old, ['ends_on' => $lastDay]);
        });
    }

    /** Delete files of imports nobody finished. */
    public function prune(): int
    {
        $old = AttendanceImport::whereIn('status', ['uploaded', 'preview'])->where('updated_at', '<', now()->subDays(7))->get();
        $old->each(fn ($import) => $this->discard($import));

        return $old->count();
    }

    private function counts(AttendanceImport $import): array
    {
        $by = $import->rows()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $known = AttendanceIdentity::pluck('device_user_id')->all();
        $unmatched = $import->rows()->where('status', 'ready')->distinct()->pluck('device_user_id')->diff($known);

        return [
            'rows_total' => $by->sum(), 'rows_accepted' => $by['ready'] ?? 0, 'rows_duplicate' => $by['duplicate'] ?? 0, 'rows_rejected' => $by['rejected'] ?? 0,
            'rows_unmatched' => $unmatched->isEmpty() ? 0 : $import->rows()->where('status', 'ready')->whereIn('device_user_id', $unmatched->all())->count(),
        ];
    }

    public static function owner(?Collection $identities, string $at): ?int
    {
        $day = substr($at, 0, 10);

        return $identities?->first(fn ($i) => ($i->starts_on === null || $i->starts_on->toDateString() <= $day) && ($i->ends_on === null || $i->ends_on->toDateString() >= $day))?->employee_id;
    }

    /** @return array<string, true> "number|time" already stored */
    private function known(array $parsed): array
    {
        $ready = collect($parsed)->where('status', 'ready');
        $times = $ready->flatMap(fn ($r) => array_column($r['punches'], 'at'));
        if ($times->isEmpty()) {
            return [];
        }

        return DB::table('attendance_punches')->whereBetween('punched_at', [$times->min(), $times->max()])->get(['device_user_id', 'punched_at'])
            ->mapWithKeys(fn ($p) => [$p->device_user_id.'|'.CarbonImmutable::parse($p->punched_at)->format('Y-m-d H:i:s') => true])->all();
    }

    private function parse(int $number, array $cells, array $mapping, string $dateFormat, string $timezone): array
    {
        $cell = fn (string $field) => isset($mapping[$field]) ? trim((string) ($cells[$mapping[$field]] ?? '')) : '';
        $row = ['row_number' => $number, 'source' => array_map(fn ($i) => mb_substr((string) ($cells[$i] ?? ''), 0, 190), $mapping), 'device_user_id' => mb_substr(ltrim($cell('device_user_id'), "'"), 0, 64) ?: null, 'person_name' => mb_substr($cell('person_name'), 0, 190) ?: null, 'punches' => [], 'status' => 'ready', 'message' => null];
        $reject = fn (string $why) => ['status' => 'rejected', 'message' => $why, 'punches' => []] + $row;

        if ($row['device_user_id'] === null) {
            return $reject('No person number.');
        }
        if (preg_match('/^\d+(\.\d+)?E\+?\d+$/i', $row['device_user_id'])) {
            return $reject('The person number was changed by a spreadsheet program. Use the original export.');
        }
        $direction = $this->direction($cell('event'));
        if ($direction === false) {
            return $reject('Cannot tell whether "'.mb_substr($cell('event'), 0, 40).'" is in or out.');
        }
        $device = mb_substr($cell('device'), 0, 100) ?: null;
        $times = match (true) {
            isset($mapping['datetime']) => [[$cell('datetime'), $direction]],
            isset($mapping['time']) => [[$cell('date').' '.$cell('time'), $direction]],
            default => array_filter([$cell('clock_in') !== '' ? [$cell('date').' '.$cell('clock_in'), 'in'] : null, $cell('clock_out') !== '' ? [$cell('date').' '.$cell('clock_out'), 'out'] : null]),
        };
        if ($times === []) {
            return $reject('No clock time.');
        }
        $previous = null;
        foreach ($times as [$text, $way]) {
            $at = $this->moment($text, $dateFormat, $timezone);
            if (! $at) {
                return $reject('"'.mb_substr($text, 0, 60).'" is not a valid date and time.');
            }
            // A last clock-out earlier than the first clock-in is the next morning.
            if ($previous && $at->lt($previous)) {
                $at = $at->addDay();
            }
            if ($at->isFuture()) {
                return $reject('The time is in the future.');
            }
            if ($at->year < 2015) {
                return $reject('The date is too old. Check the device clock.');
            }
            if (! $previous || ! $at->equalTo($previous)) {
                $row['punches'][] = ['at' => $at->format('Y-m-d H:i:s'), 'direction' => $way, 'device' => $device];
            }
            $previous = $at;
        }

        return $row;
    }

    private function moment(string $text, string $dateFormat, string $timezone): ?CarbonImmutable
    {
        $text = trim(preg_replace('/\s+/', ' ', str_replace('T', ' ', $text)));
        foreach (self::TIME_FORMATS as $time) {
            $format = $dateFormat.' '.$time;
            $value = \DateTimeImmutable::createFromFormat('!'.$format, $text, new \DateTimeZone($timezone));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($value && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($value)->setTimezone(config('app.timezone'));
            }
        }

        return null;
    }

    /** @return string|null|false in, out, null when the file does not say, false when it says something else */
    private function direction(string $value): string|null|false
    {
        return match ($this->key($value)) {
            '' => null,
            'in', 'i', 'checkin', 'clockin', 'ci', '0', 'entry', 'overtimein', 'breakin', 'breakend' => 'in',
            'out', 'o', 'checkout', 'clockout', 'co', '1', 'exit', 'overtimeout', 'breakout', 'breakstart' => 'out',
            default => false,
        };
    }

    private function suggest(array $headings): array
    {
        $found = [];
        foreach (self::HEADINGS as $field => $names) {
            foreach ($names as $name) {
                foreach ($headings as $i => $heading) {
                    if ($this->key($heading) === $name && ! in_array($i, $found, true)) {
                        $found[$field] = $i;
                        continue 3;
                    }
                }
            }
        }

        return $found;
    }

    /** Date formats that fit the most samples. Two answers (3/4 or 4/3) means a person has to choose. */
    private function possibleFormats(array $dates): array
    {
        if (! $dates) {
            return [];
        }

        $fits = [];
        foreach (array_keys(self::DATE_FORMATS) as $format) {
            $fits[$format] = count(array_filter($dates, function ($text) use ($format) {
                $day = preg_split('/\s+\d{1,2}:|T/', $text)[0];
                $value = \DateTimeImmutable::createFromFormat('!'.$format, trim($day));
                $errors = \DateTimeImmutable::getLastErrors();

                return $value && (! $errors || $errors['warning_count'] + $errors['error_count'] === 0);
            }));
        }

        // A few unreadable rows do not hide the format of the others.
        return max($fits) * 2 < count($dates) ? [] : array_keys($fits, max($fits), true);
    }

    /** The first row that names a person column; exports often start with a title. */
    private function headerIndex(array $rows): int
    {
        foreach (array_slice($rows, 0, 15) as $i => $row) {
            if (isset($this->suggest($row)['device_user_id']) && count(array_filter($row, 'strlen')) > 1) {
                return $i;
            }
        }
        foreach (array_slice($rows, 0, 15) as $i => $row) {
            if (count(array_filter($row, 'strlen')) > 1) {
                return $i;
            }
        }

        return 0;
    }

    private function rows(AttendanceImport $import): array
    {
        if (! $import->path || ! Storage::disk('local')->exists($import->path)) {
            $this->fail('file', 'The file is no longer here. Upload it again.');
        }
        $text = (string) $this->text((string) Storage::disk('local')->get($import->path));
        $sample = implode("\n", array_slice($this->lines($text), 0, 10));
        $counts = array_map(fn ($d) => substr_count($sample, $d), [',' => ',', ';' => ';', "\t" => "\t", '|' => '|']);
        arsort($counts);
        $delimiter = array_key_first($counts);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, (string) $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($c) => trim((string) $c), $row);
            if (count($rows) > self::MAX_ROWS + 20) {
                break;
            }
        }
        fclose($stream);

        return $this->timecard($rows) ?? $rows;
    }

    /**
     * The NGTeco "Timecard Report": a block for each person, headed by "Employee,,,Name (number)", with a row for each day
     * and further rows without a date for more clock times on the same day. Turned into one plain table.
     * Rows keep their place in the file, so a message about row 40 is about row 40 of the file.
     *
     * @return array<int, array<int, string>>|null null when the file is not such a report
     */
    private function timecard(array $rows): ?array
    {
        $table = [self::TIMECARD];
        $weekdays = [];
        $person = $columns = null;
        $date = '';
        foreach ($rows as $i => $row) {
            $keys = array_map(fn ($c) => $this->key($c), $row);
            if ($keys[0] === 'employee') {
                $text = implode(' ', array_filter(array_slice($row, 1), 'strlen'));
                $person = preg_match('/^(.*)\(([^()]+)\)$/su', $text, $m) ? [trim($m[2]), trim($m[1])] : ['', $text];
                $date = '';
            } elseif ($keys[0] === 'date' && in_array('in', $keys, true) && in_array('out', $keys, true)) {
                // "Date" stands over two columns: the weekday and the date.
                $columns = ['date' => ($keys[1] ?? null) === '' ? 1 : 0, 'in' => array_search('in', $keys, true), 'out' => array_search('out', $keys, true)];
            } elseif ($person && $columns) {
                $day = $row[$columns['date']] ?? '';
                if (preg_match('/^\d+\D\w+\D\d+$/', $day)) {
                    $date = $day;
                    if ($columns['date'] === 1) {
                        $weekdays[$day] = $keys[0];
                    }
                } elseif (implode('', array_slice($row, 0, $columns['date'] + 1)) !== '') {
                    continue; // totals and other headings
                }
                [$in, $out] = [$row[$columns['in']] ?? '', $row[$columns['out']] ?? ''];
                if ($in !== '' || $out !== '') {
                    $table[$i] = [...$person, $date, $in, $out];
                }
            }
        }
        if (! $person || ! $columns) {
            return null;
        }

        // The weekday beside each date tells 6 July from 7 June, so nobody has to choose.
        $formats = array_values(array_filter(array_keys(self::DATE_FORMATS), fn ($format) => $weekdays && collect($weekdays)->every(
            fn ($weekday, $day) => ($value = \DateTimeImmutable::createFromFormat('!'.$format, (string) $day)) && $value->format($format) === (string) $day && str_starts_with($weekday, strtolower($value->format('D')))
        )));
        if (count($formats) === 1) {
            foreach (array_slice(array_keys($table), 1) as $i) {
                $value = \DateTimeImmutable::createFromFormat('!'.$formats[0], $table[$i][2]);
                $table[$i][2] = $value ? $value->format('Y-m-d') : $table[$i][2];
            }
        }

        return $table;
    }

    /** The file as UTF-8 text, or null when it is not a text file. */
    private function text(string $bytes): ?string
    {
        $text = match (true) {
            str_starts_with($bytes, "\xEF\xBB\xBF") => substr($bytes, 3),
            str_starts_with($bytes, "\xFF\xFE") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($bytes, "\xFE\xFF") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($bytes, 'UTF-8') => $bytes,
            default => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };

        return str_contains($text, "\0") || str_starts_with($text, 'PK') || str_starts_with($text, '%PDF') ? null : str_replace("\r", "\n", str_replace("\r\n", "\n", $text));
    }

    private function lines(string $text): array
    {
        return array_values(array_filter(explode("\n", $text), fn ($l) => trim($l) !== ''));
    }

    private function key(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($value));
    }

    private function deleteFile(AttendanceImport $import): void
    {
        if ($import->path) {
            Storage::disk('local')->delete($import->path);
            AttendanceImport::whereKey($import->id)->update(['path' => null]);
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
