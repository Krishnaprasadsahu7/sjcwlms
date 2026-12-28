<?php

namespace App\Services\Quiz;

use App\Models\Course;
use App\Models\Question;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Adds the questions of an uploaded .xlsx or .csv file (see QuestionTemplate) to a quiz: all of them, or none. */
class QuestionImporter
{
    public const MAX_ROWS = 500;

    /** Sheet rows read at most (blank rows included); anything further down refuses the file. */
    private const MAX_SHEET_ROWS = 5000;

    private const OPTIONS = ['a', 'b', 'c', 'd', 'e', 'f'];

    public function __construct(private QuestionWriter $writer) {}

    /** @param  array<string, mixed>  $extra  attributes set on every created question */
    public function import(string $path, Course $course, User $actor, array $extra = []): ImportReport
    {
        $report = new ImportReport;
        [$rows, $truncated, $badEncoding, $formulas] = $this->read($path);
        if ($badEncoding) {
            return $this->refuse($report, 'Some characters could not be read. Save the file as "CSV UTF-8" or .xlsx and upload it again.');
        }
        if ($rows === null) {
            return $this->refuse($report, 'The file could not be read. Upload an .xlsx or .csv file made from the template.');
        }

        $header = [];
        foreach (($rows[0] ?? []) as $i => $cell) {
            $key = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $this->text($cell))));
            $header[$key] ??= $i;
        }
        $missing = array_diff(['type', 'question', 'correct'], array_keys($header));
        if ($missing !== []) {
            return $this->refuse($report, 'The first row must have the column names from the template. Missing: '.implode(', ', $missing).'.');
        }

        $filled = [];
        $formulaColumns = [];
        foreach (array_slice($rows, 1, preserve_keys: true) as $index => $raw) {
            $cells = [];
            foreach ($header as $name => $i) {
                $cells[$name] = $this->text($raw[$i] ?? null);
                if (isset($formulas[$index][$i])) {
                    $formulaColumns[$index + 1][] = $name;
                }
            }
            if (implode('', $cells) !== '') {
                $filled[$index + 1] = $cells;
            }
        }
        if ($truncated || count($filled) > self::MAX_ROWS) {
            return $this->refuse($report, 'A file can hold at most '.self::MAX_ROWS.' questions. Split it into smaller files.');
        }
        if ($filled === []) {
            return $this->refuse($report, 'The file has no questions. Fill them in under the column names.');
        }

        $questions = [];
        foreach ($filled as $row => $cells) {
            // A formula's text is not what the teacher meant, so nothing else about the row is worth checking.
            [$data, $problems] = isset($formulaColumns[$row])
                ? [[], array_map(fn (string $name) => "Column $name holds a formula; type the value instead.", $formulaColumns[$row])]
                : $this->check($cells);
            if ($problems !== []) {
                $report->errors[] = ['row' => $row, 'message' => implode(' ', $problems)];
            } else {
                $questions[] = $data;
            }
        }
        if ($report->errors !== []) {
            return $report;
        }

        DB::transaction(function () use ($questions, $course, $extra, $actor) {
            $position = $this->lastPosition($course, $extra['lesson_id'] ?? null);
            foreach ($questions as $data) {
                $question = (new Question)->forceFill(['course_id' => $course->id, 'position' => ++$position] + $extra);
                $this->writer->save($question, $data);
            }
            Audit::log('questions.imported', $course, ['count' => count($questions), 'course_id' => $course->id] + $extra, $actor);
        });
        $report->added = count($questions);

        return $report;
    }

    /** The last position used in the quiz being imported into, locked until the transaction ends. */
    private function lastPosition(Course $course, ?int $lessonId): int
    {
        $quiz = $lessonId === null
            ? QuizDefinition::forCourse($course)
            : QuizDefinition::forLesson($course->lessons()->findOrFail($lessonId));

        return (int) $quiz->questions()->lockForUpdate()->max('position');
    }

    private function refuse(ImportReport $report, string $message): ImportReport
    {
        $report->errors[] = ['row' => 1, 'message' => $message];

        return $report;
    }

    /**
     * @return array{0: list<list<mixed>>|null, 1: bool, 2: bool, 3: array<int, array<int, true>>}
     *                                                                                             rows (null when unreadable), rows left unread, CSV not UTF-8, formula cells by row and column index
     */
    private function read(string $path): array
    {
        $filter = new class(self::MAX_SHEET_ROWS) implements IReadFilter
        {
            public bool $truncated = false;

            public function __construct(private int $maxRows) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                if ($row > $this->maxRows) {
                    $this->truncated = true;

                    return false;
                }

                // The template has 11 columns; nothing past Z is ever used.
                return strlen($columnAddress) === 1;
            }
        };

        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLSX, IOFactory::READER_CSV]);
            // The CSV reader silently mangles other encodings, so refuse them before it gets the chance.
            if ($reader instanceof Csv && ! mb_check_encoding((string) file_get_contents($path), 'UTF-8')) {
                return [null, false, true, []];
            }
            $this->prepare($reader, $path);
            $reader->setReadFilter($filter);
            $book = $reader->load($path);
            $sheet = $book->getSheetByName('Questions') ?? $book->getActiveSheet();

            return [$sheet->toArray(null, false, true, false), $filter->truncated, false, $this->formulaCells($sheet)];
        } catch (\Throwable $e) {
            report($e);

            return [null, false, false, []];
        }
    }

    /** @return array<int, array<int, true>> zero-based row and column of every formula, as in toArray() */
    private function formulaCells(Worksheet $sheet): array
    {
        $formulas = [];
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            if ($sheet->getCell($coordinate)->getDataType() === DataType::TYPE_FORMULA) {
                [$column, $row] = Coordinate::indexesFromString($coordinate);
                $formulas[$row - 1][$column - 1] = true;
            }
        }

        return $formulas;
    }

    /** Excel saves CSV with ; in some regions. Guessing from the data would trip over the ; and | inside answers. */
    private function prepare(IReader $reader, string $path): void
    {
        if (! $reader instanceof Csv) {
            return;
        }
        $header = (string) file_get_contents($path, length: 1000);
        $header = strtok($header, "\r\n") ?: '';
        $counts = [',' => substr_count($header, ','), ';' => substr_count($header, ';'), "\t" => substr_count($header, "\t")];
        arsort($counts);
        $reader->setDelimiter((string) array_key_first($counts));
        // Excel CSV has no backslash escape; the default would let "C:\" swallow the rows after it.
        $reader->setEscapeCharacter('');
        // Keep cells as written: 3.10 must not become 3.1, nor +5 become 5.
        $reader->setValueBinder(new StringValueBinder);
    }

    private function text(mixed $value): string
    {
        // Excel (and the CSV reader) turn a typed TRUE or FALSE into a boolean.
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        // Like acceptedAnswers: \p{Z} takes the non-breaking spaces that pasted text carries.
        $value = (string) $value;

        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value) ?? trim($value);
    }

    /**
     * Turns a row into the question form's fields and checks them with the form's rules.
     *
     * @param  array<string, string>  $cells
     * @return array{0: array<string, mixed>, 1: list<string>} the validated fields and the problems found
     */
    private function check(array $cells): array
    {
        $cell = fn (string $name): string => $cells[$name] ?? '';
        $type = strtolower($cell('type'));
        $data = [
            'type' => $type,
            'text' => $cell('question'),
            'marks' => $cell('marks') === '' ? 1 : $cell('marks'),
            'explanation' => $cell('explanation') === '' ? null : $cell('explanation'),
        ];
        $correct = $cell('correct');
        $problems = [];
        $skip = [];

        if ($type === 'mcq') {
            $options = array_map(fn (string $letter) => $cell("option_$letter"), self::OPTIONS);
            while ($options !== [] && end($options) === '') {
                array_pop($options);
            }
            $letters = array_values(array_unique(array_filter(array_map(
                fn (string $l) => strtoupper($this->text($l)), explode(',', $correct)
            ), fn (string $l) => $l !== '')));
            $filled = array_map(fn (int $i) => strtoupper(self::OPTIONS[$i]), array_keys(array_filter($options, fn ($o) => $o !== '')));

            if (in_array('', $options, true)) {
                $problems[] = 'Fill the options in order from option_a, without gaps.';
                $skip = ['options'];
            }
            if ($letters === []) {
                $problems[] = 'In "correct", give the letter of the right option, such as B or A,C.';
                $skip = ['options'];
            }
            foreach (array_diff($letters, $filled) as $letter) {
                $problems[] = 'In "correct", '.mb_substr($letter, 0, 20).' does not match a filled option.';
                $skip = ['options'];
            }
            $data['allow_multiple'] = count($letters) > 1;
            $data['options'] = array_map(
                fn (string $text, int $i) => ['text' => $text, 'correct' => in_array(strtoupper(self::OPTIONS[$i]), $letters, true)],
                $options, array_keys($options)
            );
        } elseif ($type === 'true_false') {
            $data['correct'] = strtolower($correct);
            if (! in_array($data['correct'], ['true', 'false'], true)) {
                $problems[] = 'In "correct", write TRUE or FALSE.';
                $skip = ['correct'];
            }
        } elseif ($type === 'fill_blank') {
            // Blanks are separated by ";" and the alternatives of one blank by "|".
            $groups = rtrim($correct, "; \t");
            $data['blanks'] = $groups === '' ? [] : array_map(fn (string $g) => str_replace('|', "\n", $g), explode(';', $groups));
        } else {
            $problems[] = 'Type must be MCQ, TRUE_FALSE or FILL_BLANK.';
            $skip = ['type'];
        }

        $validator = Validator::make($data, QuestionRules::rules(), QuestionRules::messages(), QuestionRules::attributes());
        $validator->after(fn ($v) => QuestionRules::after($v, $data));

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                // A field already explained above in the file's own words is not repeated in the form's.
                if (! in_array(explode('.', $field)[0], $skip, true) || str_contains($field, '.text')) {
                    array_push($problems, ...$messages);
                }
            }
        }

        return $problems === [] ? [$validator->validated(), []] : [[], array_values(array_unique($problems))];
    }
}
