<?php

namespace App\Services\Tasks;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Reads a board exported from monday.com ("Export board to Excel") into plain task rows.
 *
 * The export has the board name on top, then for each group: the group name, a header
 * row (Name, Person, Status, Date, ...), the items, and a totals row with no name.
 * Subitems sit under their item, behind their own "Subitems | Name | ..." header.
 * Column names are chosen by each team, so the common ones are matched by name.
 */
class MondayExportReader
{
    public const MAX_TASKS = 1000;

    private const MAX_ROWS = 6000;

    private const NAME = ['name', 'item', 'item name', 'task', 'task name', 'title'];

    /** Field => column names, best first. */
    private const COLUMNS = [
        'person' => ['person', 'people', 'owner', 'assignee', 'assigned to', 'assigned', 'responsible', 'responsible person'],
        'status' => ['status', 'task status', 'progress status', 'state', 'stage'],
        'priority' => ['priority', 'task priority'],
        'due' => ['due date', 'due', 'deadline', 'timeline end', 'end date', 'end', 'date', 'timeline'],
        'start' => ['start date', 'start', 'timeline start'],
        'done' => ['completion date', 'date completed', 'completed on', 'completed date', 'done date', 'date done'],
        'notes' => ['description', 'notes', 'note', 'details', 'long text', 'text', 'comments'],
        'group' => ['group', 'group name'],
        'ref' => ['item id auto generated', 'item id', 'pulse id'],
    ];

    private array $tasks = [];

    private array $ignored = [];

    private array $badDates = [];

    /**
     * @return array{tasks: list<array>, ignored: list<string>, bad_dates: list<string>}
     */
    public function read(string $path, string $extension): array
    {
        $this->tasks = $this->ignored = $this->badDates = [];

        try {
            $reader = IOFactory::createReader(match (strtolower($extension)) { 'xls' => 'Xls', 'csv' => 'Csv', default => 'Xlsx' });
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class(self::MAX_ROWS) implements IReadFilter {
                public function __construct(private int $rows)
                {
                }

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= $this->rows && strlen($columnAddress) <= 2;
                }
            });
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'This file could not be opened. Export the board from monday.com again and upload the Excel file.']);
        }

        foreach ($book->getWorksheetIterator() as $sheet) {
            $this->readSheet($sheet->toArray(null, false, false, false), $sheet->getTitle());
        }
        $book->disconnectWorksheets();

        if ($this->tasks === []) {
            throw ValidationException::withMessages(['file' => 'No tasks were found. The file needs a header row that starts with "Name", as in a monday.com board export.']);
        }
        if (count($this->tasks) > self::MAX_TASKS) {
            throw ValidationException::withMessages(['file' => 'This file has '.number_format(count($this->tasks)).' tasks. Import at most '.number_format(self::MAX_TASKS).' at a time: export one board or group at a time.']);
        }

        return ['tasks' => $this->tasks, 'ignored' => array_keys($this->ignored), 'bad_dates' => array_slice($this->badDates, 0, 20)];
    }

    private function readSheet(array $rows, string $sheet): void
    {
        $rows = array_values(array_filter(
            array_map(fn (array $row) => array_map(fn ($cell) => $this->cell($cell), $row), $rows),
            fn (array $row) => array_filter($row, fn ($cell) => $cell !== '') !== []
        ));

        $board = null;
        $group = null;
        $columns = null;      // of the items
        $subColumns = null;   // of the subitems under the current item
        $parent = null;

        foreach ($rows as $i => $row) {
            if ($this->isSubitemHeader($row)) {
                $subColumns = $this->columns($row, 1);
                continue;
            }
            if ($this->isHeader($row)) {
                $columns = $this->columns($row, 0);
                $subColumns = null;
                $parent = null;
                continue;
            }

            $onlyFirst = count(array_filter($row, fn ($cell) => $cell !== '')) === 1 && ($row[0] ?? '') !== '';
            if ($onlyFirst && isset($rows[$i + 1]) && $this->isHeader($rows[$i + 1])) {
                $group = (string) $row[0];
                continue;
            }
            if ($columns === null) {
                // The lines above the first group: the board's name, then its description.
                $board ??= $onlyFirst ? (string) $row[0] : null;
                continue;
            }

            $isSubitem = $subColumns !== null && ($row[0] ?? '') === '' && ($row[$subColumns['name']] ?? '') !== '';
            $map = $isSubitem ? $subColumns : $columns;
            $name = trim((string) ($row[$map['name']] ?? ''));
            if ($name === '') {
                continue; // totals under a group
            }
            if (! $isSubitem) {
                $subColumns = null;
                $parent = $name;
            }

            $this->noteIgnored($row, $map);
            $this->tasks[] = $this->task($row, $map, $name, $isSubitem ? $parent : null, $group, $board ?? $sheet);
        }
    }

    private function task(array $row, array $map, string $name, ?string $parent, ?string $group, string $board): array
    {
        $value = fn (string $field) => isset($map[$field]) ? ($row[$map[$field]] ?? '') : '';

        [$dueRaw, $startRaw] = [$value('due'), $value('start')];
        // "2026-03-01 - 2026-03-05" in one Timeline cell.
        if (is_string($dueRaw) && preg_match('/^(.*\d.*?)\s+(?:-|–|—|to)\s+(.*\d.*)$/u', $dueRaw, $range)) {
            [$startRaw, $dueRaw] = [$startRaw === '' ? $range[1] : $startRaw, $range[2]];
        }
        [$startDate, $startTime] = $this->date($startRaw, $name);
        [$dueDate, $dueTime] = $this->date($dueRaw, $name);
        [$doneDate, $doneTime] = $this->date($value('done'), $name);
        if ($startDate && $dueDate && $startDate.' '.($startTime ?? '00:00') > $dueDate.' '.($dueTime ?? '23:59')) {
            $startDate = $startTime = null;
        }

        $status = trim((string) $value('status'));
        $title = $parent ? $parent.': '.$name : $name;

        return [
            'title' => Str::limit($title, 187),
            'full_title' => mb_strlen($title) > 190 ? $title : null,
            'parent' => $parent,
            'group' => trim((string) $value('group')) ?: ($group ?? 'Tasks'),
            'board' => $board,
            'person' => trim((string) $value('person')),
            'status' => $this->status($status),
            'raw_status' => $status,
            'priority' => $this->priority((string) $value('priority')),
            'start_date' => $startDate,
            'start_time' => $startTime,
            'due_date' => $dueDate,
            'due_time' => $dueTime,
            'done_at' => $doneDate ? $doneDate.' '.($doneTime ?? '12:00') : null,
            'notes' => trim((string) $value('notes')),
            'ref' => ($ref = trim((string) $value('ref'))) !== '' ? Str::limit('monday:'.$ref, 60, '') : null,
        ];
    }

    private function isHeader(array $row): bool
    {
        if (! in_array($this->normal($row[0] ?? ''), self::NAME, true)) {
            return false;
        }
        $known = array_merge(['subitems'], ...array_values(self::COLUMNS));
        $others = array_filter(array_map(fn ($cell) => $this->normal($cell), array_slice($row, 1)));

        return array_intersect($others, $known) !== [] || count($others) >= 2;
    }

    private function isSubitemHeader(array $row): bool
    {
        return in_array($this->normal($row[0] ?? ''), ['subitems', 'subitem'], true)
            && in_array($this->normal($row[1] ?? ''), self::NAME, true);
    }

    /** Field => column position, plus the header names for reporting what was left out. */
    private function columns(array $header, int $name): array
    {
        $names = array_map(fn ($cell) => $this->normal($cell), $header);
        $map = ['name' => $name];

        foreach (self::COLUMNS as $field => $options) {
            foreach ($options as $option) {
                $at = array_search($option, $names, true);
                if ($at !== false && ! in_array($at, $map, true)) {
                    $map[$field] = $at;
                    continue 2;
                }
            }
            // "Design status", "Content owner": take the first column with the word in it.
            if (in_array($field, ['person', 'status', 'priority'], true)) {
                foreach ($names as $at => $label) {
                    if (! in_array($at, $map, true) && preg_match($field === 'person' ? '/\b(owner|person|assignee)\b/' : '/\b'.$field.'\b/', $label)) {
                        $map[$field] = $at;
                        continue 2;
                    }
                }
            }
        }

        return $map + ['labels' => $header];
    }

    private function noteIgnored(array $row, array $map): void
    {
        $used = array_diff_key($map, ['labels' => 1]);
        foreach ($row as $at => $cell) {
            $label = trim((string) ($map['labels'][$at] ?? ''));
            if ($cell !== '' && $label !== '' && ! in_array($at, $used, true) && $this->normal($label) !== 'subitems') {
                $this->ignored[$label] = true;
            }
        }
    }

    /** @return array{0: ?string, 1: ?string}  [Y-m-d, H:i or null when no time was given] */
    private function date(mixed $raw, string $task): array
    {
        if ($raw === '' || $raw === null) {
            return [null, null];
        }

        try {
            if (is_numeric($raw)) {
                if ($raw < 20000 || $raw > 80000) {
                    throw new \InvalidArgumentException('Not a date');
                }
                $date = ExcelDate::excelToDateTimeObject(round((float) $raw * 1440) / 1440);
                $hasTime = fmod((float) $raw, 1) > 0.0001;

                return [$date->format('Y-m-d'), $hasTime ? $date->format('H:i') : null];
            }

            $text = trim((string) $raw);
            if (! preg_match('/\d/', $text)) {
                throw new \InvalidArgumentException('Not a date');
            }
            // 05/03/2026 is read as day/month, as written in Uganda.
            if (preg_match('#^(\d{1,2})[/.](\d{1,2})[/.](\d{4})(.*)$#', $text, $p)) {
                $text = $p[2] > 12 ? "{$p[3]}-{$p[1]}-{$p[2]}{$p[4]}" : "{$p[3]}-{$p[2]}-{$p[1]}{$p[4]}";
            }
            $date = Carbon::parse($text);

            return [$date->format('Y-m-d'), preg_match('/\d{1,2}:\d{2}|\d\s*[ap]m\b/i', $text) ? $date->format('H:i') : null];
        } catch (\Throwable) {
            $this->badDates[] = Str::limit($task, 60).': "'.Str::limit((string) $raw, 40).'"';

            return [null, null];
        }
    }

    private function status(string $raw): string
    {
        $status = $this->normal($raw);

        return match (true) {
            $status === '' => 'not_started',
            (bool) preg_match('/\b(not|un)\s*(done|complete|completed|started)\b|^(to do|todo|new|planned|backlog|pending|upcoming)$/', $status) => 'not_started',
            (bool) preg_match('/\b(done|complete|completed|finished|closed)\b/', $status) => 'completed',
            default => 'in_progress', // "Working on it", "Stuck", "Waiting for review"...
        };
    }

    private function priority(string $raw): string
    {
        $priority = $this->normal($raw);

        return match (true) {
            (bool) preg_match('/critical|urgent|highest/', $priority) => 'urgent',
            str_contains($priority, 'high') => 'high',
            str_contains($priority, 'low') => 'low',
            default => 'medium',
        };
    }

    private function cell(mixed $cell): string|int|float
    {
        if (is_int($cell)) {
            return $cell;
        }
        if (is_float($cell)) {
            return floor($cell) === $cell && abs($cell) < 1e15 ? (int) $cell : $cell;
        }

        return trim(str_replace("\u{00A0}", ' ', (string) $cell));
    }

    /** Lower case, letters and digits only: "Timeline - End" => "timeline end". */
    private function normal(mixed $cell): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $cell)));
    }
}
