<?php

namespace App\Services\HR;

use Illuminate\Support\Str;

/**
 * Lays the organisation chart out on landscape A4 pages, for printing and PDF:
 * one page when it is readable, otherwise an overview and a page for each team.
 * The screen version (screenPages) has no paper margins and larger cards.
 * Every box and line gets a fixed position, because the PDF writer cannot do
 * the flexible layout the web page uses.
 */
class OrgChartSheet
{
    /** A4 landscape in pixels at 96 dpi. */
    public const WIDTH = 1122;
    public const HEIGHT = 793;
    private const MARGIN = 32;
    private const HEADER = 48;
    /** Below this scale the names are too small to read, so the chart is split over pages. */
    private const READABLE = 0.7;

    private const CARD = 190;
    private const GAP = 16;
    private const DROP = 36;
    private const STACK_GAP = 10;
    /** People without a team of their own are stacked, this many to a column. */
    private const STACK = 6;

    /** On screen: about five cards across the page, so names stay easy to read. */
    private const SCREEN_READABLE = 1.15;
    private const SCREEN_LARGEST = 1.5;
    private const SCREEN_CARD = 164;
    private const SCREEN_MARGIN = 10;
    private const SCREEN_ACROSS = 5;

    private bool $screen = false;
    /** On screen, whether the first team without open teams below it is spread over the width. */
    private bool $spread = false;
    private int $card = self::CARD;
    private int $stackGap = self::STACK_GAP;

    private array $cards = [];
    private array $lines = [];

    /** The same chart for the web page: as wide as the page body, and as high as it needs. */
    public function screenPages(array $tree, array $closed = []): array
    {
        $sheet = new self();
        $sheet->screen = true;
        $sheet->card = self::SCREEN_CARD;
        // Room for the button under a card.
        $sheet->stackGap = 20;

        return $sheet->pages($tree, $closed);
    }

    /**
     * @param  list<array>  $tree  from OrgChartService::build()
     * @param  list<int>  $closed  people whose team is left out
     * @return list<array{team: ?string, leader: ?int, scale: float, cards: list<array>, lines: list<array>}>
     */
    public function pages(array $tree, array $closed = [], ?string $team = null, ?int $leader = null): array
    {
        $page = ['team' => $team, 'leader' => $leader] + $this->best($tree, $closed);
        if ($page['scale'] >= ($this->screen ? self::SCREEN_READABLE : self::READABLE)) {
            return [$page];
        }

        // Split where the chart first branches into several teams.
        $level = $tree;
        do {
            $leaders = array_values(array_filter($level, fn (array $person) => $person['children'] && ! in_array($person['id'], $closed, true)));
            $level = count($leaders) === 1 ? $leaders[0]['children'] : [];
        } while ($level);
        if (! $leaders) {
            return [$page];
        }

        $pages = [['team' => $team, 'leader' => $leader] + $this->best($tree, [...$closed, ...array_column($leaders, 'id')])];
        foreach ($leaders as $lead) {
            array_push($pages, ...$this->pages([$lead], $closed, $lead['name'], $lead['id']));
        }

        return $pages;
    }

    private function best(array $tree, array $closed): array
    {
        $this->spread = $this->screen;
        $page = $this->layout($tree, $closed);
        if (! $this->screen || $page['scale'] >= self::SCREEN_READABLE) {
            return $page;
        }
        $this->spread = false;
        $narrow = $this->layout($tree, $closed);

        return $narrow['scale'] > $page['scale'] ? $narrow : $page;
    }

    private function layout(array $tree, array $closed): array
    {
        $this->cards = $this->lines = [];
        $x = $height = 0;
        foreach ($tree as $person) {
            $branch = $this->measure($person, array_flip($closed), count($tree) === 1);
            $this->place($branch, $x, 0);
            $x += $branch['width'] + self::GAP * 2;
            $height = max($height, $branch['height']);
        }
        $width = max(1, $x - self::GAP * 2);
        $height = max(1, $height);

        $scale = $this->screen
            ? min(self::SCREEN_LARGEST, (self::WIDTH - self::SCREEN_MARGIN * 2) / $width)
            : min(1.1, (self::WIDTH - self::MARGIN * 2) / $width, (self::HEIGHT - self::MARGIN * 2 - self::HEADER) / $height);

        $left = (self::WIDTH - $width * $scale) / 2;
        $top = $this->screen ? self::SCREEN_MARGIN : self::MARGIN + self::HEADER;
        $fit = fn (array $box) => [
            'x' => round($left + $box['x'] * $scale, 2),
            'y' => round($top + $box['y'] * $scale, 2),
            'w' => round($box['w'] * $scale, 2),
            'h' => round($box['h'] * $scale, 2),
        ] + $box;

        return [
            'scale' => $scale,
            'height' => $this->screen ? (int) ceil($height * $scale) + self::SCREEN_MARGIN * 2 + 6 : self::HEIGHT - 2,
            'cards' => array_map($fit, $this->cards),
            'lines' => array_map($fit, $this->lines),
        ];
    }

    /** The size of a person's card and everything under it. */
    private function measure(array $person, array $closed, bool $first = false): array
    {
        $isClosed = isset($closed[$person['id']]);
        $text = $this->text($person, $isClosed);
        $branches = [];
        if (! $isClosed) {
            [$leaders, $others] = collect($person['children'])->partition(fn (array $child) => $child['children'] && ! ($this->screen && isset($closed[$child['id']])));
            $only = $first && count($person['children']) === 1;
            foreach ($leaders as $child) {
                $branches[] = [$this->measure($child, $closed, $only)];
            }
            foreach ($others->chunk($this->spread && $first ? max(1, (int) ceil($others->count() / max(1, self::SCREEN_ACROSS - $leaders->count()))) : self::STACK) as $stack) {
                $branches[] = $stack->map(fn (array $child) => $this->measure($child, $closed))->values()->all();
            }
        }

        $columns = array_map(fn (array $stack) => [
            'people' => $stack,
            'width' => max(array_column($stack, 'width')),
            'height' => array_sum(array_column($stack, 'height')) + $this->stackGap * (count($stack) - 1),
        ], $branches);
        $teamWidth = $columns ? array_sum(array_column($columns, 'width')) + self::GAP * (count($columns) - 1) : 0;

        return [
            'person' => $person, 'closed' => $isClosed, 'text' => $text['lines'], 'card' => $text['height'], 'columns' => $columns, 'team' => $teamWidth,
            'width' => max($this->card, $teamWidth),
            'height' => $text['height'] + ($columns ? self::DROP + max(array_column($columns, 'height')) : 0),
        ];
    }

    private function place(array $branch, float $x, float $y): void
    {
        $middle = $x + $branch['width'] / 2;
        $this->cards[] = [
            'x' => $middle - $this->card / 2, 'y' => $y, 'w' => $this->card, 'h' => $branch['card'],
            'text' => $branch['text'], 'executive' => $branch['person']['executive'],
            'person' => $branch['person'], 'closed' => $branch['closed'],
        ];
        if (! $branch['columns']) {
            return;
        }

        $bar = $y + $branch['card'] + self::DROP / 2;
        $this->line($middle, $y + $branch['card'], $middle, $bar);
        $centres = [];
        $left = $x + ($branch['width'] - $branch['team']) / 2;
        foreach ($branch['columns'] as $column) {
            $centre = $left + $column['width'] / 2;
            $top = $bar + self::DROP / 2;
            // On screen, people above each other branch off a line beside them: they share a supervisor.
            $beside = $this->screen && count($column['people']) > 1 ? $centre - $this->card / 2 - 6 : null;
            $centres[] = $beside ?? $centre;
            if ($beside === null) {
                $this->line($centre, $bar, $centre, $top);
            }
            foreach ($column['people'] as $i => $child) {
                if ($beside !== null) {
                    $level = $top + $child['card'] / 2;
                    $this->line($beside, $level, $beside + 6, $level);
                    if ($i === count($column['people']) - 1) {
                        $this->line($beside, $bar, $beside, $level);
                    }
                } elseif ($i > 0) {
                    $this->line($centre, $top - $this->stackGap, $centre, $top);
                }
                $this->place($child, $centre - $child['width'] / 2, $top);
                $top += $child['height'] + $this->stackGap;
            }
            $left += $column['width'] + self::GAP;
        }
        // Reaches the manager's own line too, when the outer columns differ in width.
        $this->line(min([$middle, ...$centres]), $bar, max([$middle, ...$centres]), $bar);
    }

    private function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->lines[] = ['x' => $x1 - 1, 'y' => $y1 - ($y1 === $y2 ? 1 : 0), 'w' => $x2 - $x1 + 2, 'h' => max(2, $y2 - $y1)];
    }

    /** The card's text, broken into lines here so its height is known. */
    private function text(array $person, bool $closed): array
    {
        $lines = [];
        $height = 9;
        $add = function (?string $text, int $length, int $most, int $size, int $step, string $class) use (&$lines, &$height) {
            $rows = self::wrap((string) $text, $length);
            if (count($rows) > $most) {
                $rows = array_slice($rows, 0, $most);
                $rows[$most - 1] = mb_substr($rows[$most - 1], 0, $length - 1).'…';
            }
            foreach ($rows as $row) {
                $lines[] = ['text' => $row, 'top' => $height, 'size' => $size, 'step' => $step, 'class' => $class];
                $height += $step;
            }
        };
        // Fewer letters fit on the narrower cards of the screen.
        [$name, $title, $small] = $this->screen ? [20, 25, 27] : [23, 29, 31];
        $add($person['name'], $name, 2, 11, 15, 'name');
        $add($person['title'] ?? 'Job title not set', $title, 2, 10, 13, 'title');
        $add($person['department'], $small, 1, 9, 12, 'department');
        if ($closed && $person['children']) {
            $add($person['reports'].' '.Str::plural('person', $person['reports']).' in this team', $small, 1, 9, 12, 'department');
        }

        return ['lines' => $lines, 'height' => $height + 8];
    }

    /** Word wrap that counts letters, not bytes, so accented names wrap correctly. */
    private static function wrap(string $text, int $length): array
    {
        $rows = [];
        $row = '';
        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            foreach (mb_str_split($word, $length) as $part) {
                if ($row !== '' && mb_strlen($row.' '.$part) > $length) {
                    $rows[] = $row;
                    $row = $part;
                } else {
                    $row = trim($row.' '.$part);
                }
            }
        }

        return $row === '' ? $rows : [...$rows, $row];
    }
}
