<?php

namespace App\Services\Learning;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Quiz and exam questions from a spreadsheet. The template follows Blooket's layout
 * (one question per row, up to four answers, correct answers given by number), so a file
 * already prepared for Blooket can be uploaded as it is. The older CSV template with
 * option_a–option_d columns still works too.
 */
class QuestionSpreadsheet
{
    public const MAX_QUESTIONS = 500;

    private const HEADER_ROW = 2;

    private const COLUMNS = [
        'Question #' => 11,
        'Question Text' => 52,
        'Answer 1' => 24,
        'Answer 2' => 24,
        "Answer 3\n(Optional)" => 24,
        "Answer 4\n(Optional)" => 24,
        "Correct Answer(s)\n(Only Include Answer #)" => 24,
        "Marks\n(Optional, 1 if blank)" => 16,
        "Question Type\n(Optional)" => 20,
    ];

    private const TYPES = [
        'multiple choice' => 'multiple_choice', 'true false' => 'true_false',
        'short text' => 'short_text', 'short answer' => 'short_text',
        'long text' => 'long_text', 'long answer' => 'long_text', 'essay' => 'long_text',
    ];

    /** Heading (letters only, start of the text) => field. Blooket's "Time Limit" is not used here. */
    private const HEADINGS = [
        'questiontype' => 'type', 'questiontext' => 'text', 'correct' => 'correct', 'marks' => 'marks',
        'answer1' => 'a1', 'answer2' => 'a2', 'answer3' => 'a3', 'answer4' => 'a4',
        'optiona' => 'a1', 'optionb' => 'a2', 'optionc' => 'a3', 'optiond' => 'a4',
    ];

    public function template(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Questions');
        $last = Coordinate::stringFromColumnIndex(count(self::COLUMNS));
        $end = self::HEADER_ROW + self::MAX_QUESTIONS;

        $sheet->mergeCells("A1:{$last}1")->setCellValue('A1', 'ElevateHer360 question template. Replace the three examples with your own questions, one per row, and keep the headings below.');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('800000');
        $sheet->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $column = 1;
        foreach (self::COLUMNS as $heading => $width) {
            $letter = Coordinate::stringFromColumnIndex($column++);
            $sheet->setCellValue($letter.self::HEADER_ROW, $heading);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $sheet->getStyle('A'.self::HEADER_ROW.":{$last}".self::HEADER_ROW)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '800000']],
            'alignment' => ['wrapText' => true, 'horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(34);

        // Text format, or Excel turns answers such as "1,4" and "1/2" into numbers and dates.
        $body = 'A'.(self::HEADER_ROW + 1).":{$last}{$end}";
        $sheet->getStyle($body)->applyFromArray([
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E4E7EC']]],
        ]);
        $sheet->getStyle('B'.(self::HEADER_ROW + 1).":G{$end}")->getNumberFormat()->setFormatCode('@');

        for ($i = 1; $i <= self::MAX_QUESTIONS; $i++) {
            $sheet->setCellValue('A'.(self::HEADER_ROW + $i), $i);
        }
        $examples = [
            ["What's 2 + 2?", '4', '3', '1', 'Four', '1,4', 1, 'Multiple choice'],
            ['The Earth orbits the Sun.', 'True', 'False', null, null, '1', 1, 'True / False'],
            ['In one sentence, what is a customer?', null, null, null, null, null, 2, 'Short text'],
        ];
        foreach ($examples as $i => $cells) {
            foreach ($cells as $c => $value) {
                if ($value !== null) {
                    $cell = Coordinate::stringFromColumnIndex($c + 2).(self::HEADER_ROW + 1 + $i);
                    is_string($value) ? $sheet->setCellValueExplicit($cell, $value, 's') : $sheet->setCellValue($cell, $value);
                }
            }
        }

        $types = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Question type')->setError('Choose a type from the list, or leave it blank.')
            ->setFormula1('"Multiple choice,True / False,Short text,Long text"');
        $sheet->setDataValidation("I".(self::HEADER_ROW + 1).":I{$end}", $types);
        $sheet->freezePane('C'.(self::HEADER_ROW + 1));

        $help = $book->createSheet()->setTitle('How to fill it in');
        $help->getColumnDimension('A')->setWidth(110);
        foreach ([
            'How to fill in the question template',
            'Write one question per row on the "Questions" sheet. Rows without question text are ignored.',
            'Multiple choice: fill in at least Answer 1 and Answer 2, then put the NUMBER of the correct answer (1, 2, 3 or 4), not its text.',
            'If more than one answer is right, list the numbers with commas, such as 1,4. The participant picks one, and any of them earns the marks.',
            'True / False: put True and False as the answers and the number of the right one, or choose the type and write true or false.',
            'Short text and Long text: leave the answers blank. You mark these yourself.',
            'Marks: leave blank for 1 mark.',
            'Files made for Blooket can be uploaded as they are. The time limit column is ignored; set the time for the whole quiz instead.',
            'Uploading adds to the questions already there. If any row has a mistake, nothing is added and you are told which rows to fix.',
        ] as $i => $line) {
            $help->setCellValueExplicit('A'.($i + 1), $line, 's');
            $help->getStyle('A'.($i + 1))->getAlignment()->setWrapText(true);
        }
        $help->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('800000');
        $book->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($book))->save('php://output');
        $book->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} [question attributes, problems]
     */
    public function read(UploadedFile $file): array
    {
        try {
            $format = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'Xlsx' : 'Csv';
            $reader = IOFactory::createReader($format)->setReadDataOnly(true);
            if ($format === 'Xlsx') {
                $names = $reader->listWorksheetNames($file->getRealPath());
                $reader->setLoadSheetsOnly([$names[0]]);
            }
            // Only the part of the sheet a question file can use, so a huge sheet cannot exhaust memory.
            $reader->setReadFilter(new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
            {
                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= 1100 && strlen($columnAddress) === 1 && $columnAddress <= 'P';
                }
            });
            $book = $reader->load($file->getRealPath());
            // Values as typed: formulas are not run.
            $rows = $book->getActiveSheet()->toArray(null, false, false, false);
            $book->disconnectWorksheets();
        } catch (\Throwable) {
            return [[], ['The file could not be opened. Download the template, fill it in and save it as .xlsx or .csv.']];
        }

        [$columns, $start] = $this->columns($rows);
        if (! $columns) {
            return [[], ['The headings were not found. Download the template and keep its heading row (Question Text, Answer 1, Answer 2 … Correct Answer(s)).']];
        }

        $questions = $problems = [];
        foreach (array_slice($rows, $start, null, true) as $index => $row) {
            $cell = fn (string $field): string => isset($columns[$field]) ? $this->text($row[$columns[$field]] ?? null) : '';
            $answers = array_filter([1 => $cell('a1'), 2 => $cell('a2'), 3 => $cell('a3'), 4 => $cell('a4')], fn ($a) => $a !== '');
            if ($cell('text') === '') {
                if ($answers) {
                    $problems[] = 'Row '.($index + 1).': the question text is missing.';
                }

                continue;
            }
            try {
                $questions[] = $this->question($cell('text'), $answers, $cell('correct'), $cell('marks'), $cell('type'));
            } catch (\InvalidArgumentException $e) {
                $problems[] = 'Row '.($index + 1).': '.$e->getMessage();
            }
        }

        if (! $problems && ! $questions) {
            $problems[] = 'The file has no questions under the headings.';
        }
        if (count($questions) > self::MAX_QUESTIONS) {
            $problems[] = 'Upload up to '.self::MAX_QUESTIONS.' questions at a time.';
        }

        return [$questions, $problems];
    }

    /** @return array{0: array<string, int>, 1: int} [field => column index, first row after the headings] */
    private function columns(array $rows): array
    {
        foreach (array_slice($rows, 0, 10, true) as $index => $row) {
            $found = [];
            foreach ($row as $column => $heading) {
                $heading = preg_replace('/[^a-z0-9]/', '', Str::lower($this->text($heading)));
                foreach (self::HEADINGS as $start => $field) {
                    if (str_starts_with($heading, $start)) {
                        $found[$field] ??= $column;
                    }
                }
            }
            if (isset($found['text'], $found['a1'], $found['a2'], $found['correct'])) {
                return [$found, $index + 1];
            }
        }

        return [[], 0];
    }

    /** @param array<int, string> $answers answer number => text */
    private function question(string $text, array $answers, string $correct, string $marks, string $type): array
    {
        if (mb_strlen($text) > 10000) {
            throw new \InvalidArgumentException('the question is too long.');
        }
        if ($marks !== '' && (! is_numeric($marks) || (float) $marks < 0.1 || (float) $marks > 1000)) {
            throw new \InvalidArgumentException('marks must be a number from 0.1 to 1000.');
        }

        $lower = array_map(fn ($a) => Str::lower($a), $answers);
        $sorted = $lower;
        sort($sorted);
        if ($type !== '') {
            $kind = self::TYPES[trim(preg_replace('/[^a-z]+/', ' ', Str::lower($type)))] ?? null;
            if (! $kind) {
                throw new \InvalidArgumentException('"'.Str::limit($type, 40).'" is not a question type. Use Multiple choice, True / False, Short text or Long text.');
            }
        } else {
            $kind = match (true) {
                $sorted === ['false', 'true'] => 'true_false',
                $answers === [] && $correct === '' => 'short_text',
                default => 'multiple_choice',
            };
        }

        $question = ['question_type' => $kind, 'question_text' => $text, 'options' => null, 'correct_answer' => null, 'marks' => $marks === '' ? 1 : (float) $marks];

        if ($kind === 'true_false') {
            $value = Str::lower($correct);
            $value = in_array($value, ['true', 'false'], true) ? $value : ($lower[(int) $value] ?? null);
            if (! in_array($value, ['true', 'false'], true)) {
                throw new \InvalidArgumentException('give the correct answer for this True / False question.');
            }

            return ['options' => ['true' => 'True', 'false' => 'False'], 'correct_answer' => ['value' => $value]] + $question;
        }
        if ($kind !== 'multiple_choice') {
            return $question;
        }

        if (count($answers) < 2) {
            throw new \InvalidArgumentException('a multiple-choice question needs at least two answers.');
        }
        if (count(array_unique($answers)) < count($answers)) {
            throw new \InvalidArgumentException('two of the answers are the same.');
        }
        $positions = array_flip(array_keys($answers)); // answer number => position among the filled answers
        $keys = [];
        foreach (array_filter(preg_split('/[\s,;&]+/', $correct), fn ($n) => $n !== '') as $number) {
            // The older CSV template used letters A–D.
            $number = preg_match('/^[a-d]$/i', $number) ? ord(strtolower($number)) - 96 : $number;
            if (! ctype_digit((string) $number) || ! isset($positions[(int) $number])) {
                throw new \InvalidArgumentException('the correct answer must be the number of a filled-in answer, such as 2 or 1,4.');
            }
            $keys[] = (string) $positions[(int) $number];
        }
        if (! $keys) {
            throw new \InvalidArgumentException('give the number of the correct answer.');
        }
        $keys = array_values(array_unique($keys));

        return [
            'options' => array_values($answers),
            'correct_answer' => ['value' => $keys[0]] + (count($keys) > 1 ? ['values' => $keys] : []),
        ] + $question;
    }

    private function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'True' : 'False',
            $value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText => trim($value->getPlainText()),
            default => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value)),
        };
    }
}
