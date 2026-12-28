<?php

use App\Enums\QuestionType;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\User;
use App\Services\Quiz\QuestionImporter;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

const IMPORT_HEADER = ['type', 'question', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f', 'correct', 'marks', 'explanation'];

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
    $this->tmp = sys_get_temp_dir().'/qimport-'.uniqid();
    mkdir($this->tmp);
});

afterEach(function () {
    array_map('unlink', glob($this->tmp.'/*') ?: []);
    rmdir($this->tmp);
});

/** A row keyed by column name, in template column order. */
function importRow(array $cells): array
{
    return array_map(fn ($column) => $cells[$column] ?? null, IMPORT_HEADER);
}

function mcqRow(array $cells = []): array
{
    return importRow($cells + ['type' => 'MCQ', 'question' => 'Capital of France?', 'option_a' => 'Paris', 'option_b' => 'Rome', 'correct' => 'A']);
}

function importXlsx(string $dir, array $rows, array $header = IMPORT_HEADER): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Questions')->fromArray([$header, ...$rows], null, 'A1', true);
    $path = $dir.'/'.uniqid().'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'questions.xlsx', null, null, true);
}

function importCsv(string $dir, string $content): UploadedFile
{
    $path = $dir.'/'.uniqid().'.csv';
    file_put_contents($path, $content);

    return new UploadedFile($path, 'questions.csv', 'text/csv', null, true);
}

function upload(UploadedFile $file, ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->from(route('admin.courses.quiz.edit', test()->course))
        ->post(route('admin.courses.questions.import', test()->course), ['file' => $file]);
}

/** @return list<array{row:int, message:string}> */
function importErrors(): array
{
    return session('import_errors', []);
}

it('downloads the template with both sheets, the header and example rows', function () {
    $faculty = User::factory()->faculty($this->course->department)->create();
    $response = $this->actingAs($faculty)->get(route('admin.questions.import.template'))->assertOk()
        ->assertDownload('quiz-questions-template.xlsx');
    $path = $this->tmp.'/template.xlsx';
    file_put_contents($path, $response->streamedContent());

    $book = IOFactory::load($path);
    expect($book->getSheetNames())->toBe(['Questions', 'Instructions']);
    $rows = $book->getSheetByName('Questions')->toArray(null, false, true, false);
    expect($rows[0])->toBe(IMPORT_HEADER)
        ->and(array_column(array_slice($rows, 1, 4), 0))->toBe(['MCQ', 'MCQ', 'TRUE_FALSE', 'FILL_BLANK'])
        ->and(array_column(array_slice($rows, 1, 4), 8))->toBe(['B', 'A,C', 'TRUE', 'Paris|paris;France'])
        ->and(array_filter(array_column(array_slice($rows, 5), 0)))->toBe([]);
});

it('imports the downloaded template as it is', function () {
    $response = $this->actingAs($this->admin)->get(route('admin.questions.import.template'));
    $path = $this->tmp.'/template.xlsx';
    file_put_contents($path, $response->streamedContent());

    upload(new UploadedFile($path, 'filled.xlsx', null, null, true))->assertSessionHas('status', '4 questions added.');
    expect($this->course->questions()->count())->toBe(4);
});

it('adds every question type as the form would', function () {
    upload(importXlsx($this->tmp, [
        mcqRow(['option_c' => 'Oslo', 'explanation' => 'Because.', 'marks' => 3]),
        importRow(['type' => 'mcq', 'question' => 'Primes?', 'option_a' => '2', 'option_b' => '4', 'option_c' => '5', 'correct' => ' a, c ']),
        importRow(['type' => 'true_false', 'question' => 'Sky is blue', 'correct' => 'false']),
        importRow(['type' => 'True_False', 'question' => 'Excel booleans work', 'correct' => true]),
        array_fill(0, count(IMPORT_HEADER), null),
        importRow(['type' => 'FILL_BLANK', 'question' => '___ is the capital of ___.', 'correct' => 'Paris| paris |Paname;France;', 'marks' => '']),
    ]))->assertRedirect(route('admin.courses.quiz.edit', $this->course))->assertSessionHas('status', '5 questions added.')
        ->assertSessionMissing('import_errors');

    [$mcq, $multi, $false, $true, $fill] = $this->course->questions()->with(['options', 'blankAnswers'])->get()->all();
    expect($mcq->type)->toBe(QuestionType::Mcq)
        ->and($mcq->allow_multiple)->toBeFalse()
        ->and($mcq->marks)->toBe(3)
        ->and($mcq->explanation)->toBe('Because.')
        ->and($mcq->options->pluck('text')->all())->toBe(['Paris', 'Rome', 'Oslo'])
        ->and($mcq->options->pluck('is_correct')->all())->toBe([true, false, false])
        ->and($multi->allow_multiple)->toBeTrue()
        ->and($multi->marks)->toBe(1)
        ->and($multi->explanation)->toBeNull()
        ->and($multi->options->pluck('is_correct')->all())->toBe([true, false, true])
        ->and($false->options->pluck('text')->all())->toBe(['True', 'False'])
        ->and($false->options->pluck('is_correct')->all())->toBe([false, true])
        ->and($true->options->pluck('is_correct')->all())->toBe([true, false])
        ->and($fill->marks)->toBe(1)
        ->and($fill->blankAnswers->pluck('answer_text')->all())->toBe(['Paris', 'Paname', 'France'])
        ->and($fill->blankAnswers->pluck('blank_index')->all())->toBe([0, 0, 1]);

    $log = AuditLog::where('action', 'questions.imported')->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($this->course->id)
        ->and($log->details)->toMatchArray(['count' => 5, 'course_id' => $this->course->id]);
});

it('appends after the existing questions in file order', function () {
    Question::factory()->for($this->course)->trueFalse()->create(['position' => 7]);
    upload(importXlsx($this->tmp, [mcqRow(['question' => 'First']), mcqRow(['question' => 'Second'])]))
        ->assertSessionHas('status', '2 questions added.');
    expect($this->course->questions()->pluck('position', 'text')->only(['First', 'Second'])->all())->toBe(['First' => 8, 'Second' => 9]);
});

it('saves nothing when any row is wrong and lists every bad row', function () {
    upload(importXlsx($this->tmp, [
        mcqRow(),                                                                        // 2 fine
        mcqRow(['option_c' => 'Oslo', 'option_d' => 'Bern', 'correct' => 'E']),          // 3
        importRow(['type' => 'ESSAY', 'question' => 'Discuss.']),                        // 4
        mcqRow(['option_b' => null, 'option_c' => 'Rome']),                              // 5 gap
        mcqRow(['option_b' => null]),                                                    // 6 one option
        mcqRow(['correct' => '']),                                                       // 7
        importRow(['type' => 'TRUE_FALSE', 'question' => 'Q', 'correct' => 'yes']),      // 8
        importRow(['type' => 'FILL_BLANK', 'question' => 'No gap', 'correct' => 'x']),   // 9
        importRow(['type' => 'FILL_BLANK', 'question' => 'A ___ and ___', 'correct' => 'cat']), // 10
        mcqRow(['marks' => 101]),                                                        // 11
        mcqRow(['question' => str_repeat('x', 2001)]),                                   // 12
        mcqRow(['option_a' => str_repeat('x', 501)]),                                    // 13
        mcqRow(['question' => null, 'marks' => '1.5']),                                  // 14
    ]))->assertRedirect(route('admin.courses.quiz.edit', $this->course))->assertSessionMissing('status');

    $errors = collect(importErrors())->pluck('message', 'row');
    expect(Question::count())->toBe(0)
        ->and($errors->keys()->all())->toBe(range(3, 14))
        ->and($errors[3])->toContain('E does not match a filled option')
        ->and($errors[4])->toContain('MCQ, TRUE_FALSE or FILL_BLANK')
        ->and($errors[5])->toContain('without gaps')
        ->and($errors[6])->toContain('at least 2 options')
        ->and($errors[8])->toContain('TRUE or FALSE')
        ->and($errors[9])->toContain('___')
        ->and($errors[10])->toContain('each of the 2 blanks')
        ->and($errors[14])->toContain('question')->toContain('marks')
        ->and(AuditLog::where('action', 'questions.imported')->exists())->toBeFalse();

    $this->actingAs($this->admin)->withSession(['import_errors' => importErrors()])->get(route('admin.courses.quiz.edit', $this->course))
        ->assertOk()->assertSeeText('Problem')->assertSeeText('E does not match a filled option');
});

it('reads CSV files, including ones full of semicolons and pipes', function () {
    $csv = "\xEF\xBB\xBF".implode(',', IMPORT_HEADER)."\r\n"
        ."FILL_BLANK,___ ___ ___,,,,,,,a|b;c;d,,x;y;z\r\n"
        ."\r\n"
        ."TRUE_FALSE,Water is wet,,,,,,,TRUE,2,\r\n";
    upload(importCsv($this->tmp, $csv))->assertSessionHas('status', '2 questions added.');
    expect($this->course->questions()->first()->blankAnswers->pluck('answer_text')->all())->toBe(['a', 'b', 'c', 'd']);

    // Excel in some regions saves CSV with semicolons between the columns; the blank row still counts.
    $csv = implode(';', IMPORT_HEADER)."\r\n\r\nMCQ;Q;a;b;;;;;Z;;\r\n";
    upload(importCsv($this->tmp, $csv));
    expect(importErrors())->toHaveCount(1)->and(importErrors()[0]['row'])->toBe(3);
});

it('refuses a CSV that is not UTF-8', function () {
    upload(importCsv($this->tmp, implode(',', IMPORT_HEADER)."\nTRUE_FALSE,Caf\xE9,,,,,,,TRUE,,\n"));
    expect(Question::count())->toBe(0)->and(importErrors()[0]['message'])->toContain('UTF-8');
});

it('refuses more than 500 question rows', function () {
    upload(importXlsx($this->tmp, array_fill(0, 501, mcqRow())));
    expect(Question::count())->toBe(0)->and(importErrors()[0]['message'])->toContain('500');

    // Far past the limit, after a long run of blank rows: still refused, never silently cut off.
    $rows = [mcqRow(), ...array_fill(0, 6000, array_fill(0, 11, null)), mcqRow()];
    upload(importXlsx($this->tmp, $rows));
    expect(Question::count())->toBe(0)->and(importErrors()[0]['message'])->toContain('500');
});

it('accepts exactly 500 question rows', function () {
    upload(importXlsx($this->tmp, array_fill(0, 500, mcqRow())))->assertSessionHas('status', '500 questions added.');
});

it('refuses files without the template columns or without questions', function () {
    upload(importXlsx($this->tmp, [['a', 'b']], ['name', 'email']));
    expect(importErrors()[0])->toMatchArray(['row' => 1])->and(importErrors()[0]['message'])->toContain('type, question, correct');

    upload(importXlsx($this->tmp, []));
    expect(importErrors()[0]['message'])->toContain('no questions');

    upload(importCsv($this->tmp, "PK\x03\x04 broken"));
    expect(importErrors())->not->toBeEmpty()->and(Question::count())->toBe(0);
});

it('reports a file that is not a spreadsheet at all instead of failing', function (string $bytes) {
    upload(importCsv($this->tmp, $bytes))->assertRedirect();
    expect(importErrors())->toHaveCount(1)->and(Question::count())->toBe(0);
})->with([
    'a picture' => [largePng(20, 20)],
    'nothing' => [''],
]);

it('reads the Questions sheet even when another sheet was left open', function () {
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Questions')->fromArray([IMPORT_HEADER, mcqRow()]);
    $book->createSheet()->setTitle('Instructions')->setCellValue('A1', 'help');
    $book->setActiveSheetIndex(1);
    (new Xlsx($book))->save($path = $this->tmp.'/open.xlsx');

    upload(new UploadedFile($path, 'open.xlsx', null, null, true))->assertSessionHas('status', '1 question added.');
});

it('validates the uploaded file itself', function () {
    $post = fn (array $data) => $this->actingAs($this->admin)->post(route('admin.courses.questions.import', $this->course), $data);
    $post([])->assertSessionHasErrors('file');
    $post(['file' => UploadedFile::fake()->create('q.pdf', 10)])->assertSessionHasErrors('file');
    $post(['file' => UploadedFile::fake()->create('q.xlsx', 5121)])->assertSessionHasErrors('file');
});

it('forbids staff of another department and unassigned faculty', function () {
    foreach ([
        User::factory()->deptAdmin(Department::factory()->create())->create(),
        User::factory()->faculty(Department::factory()->create())->create(),
        User::factory()->faculty($this->course->department)->create(),
    ] as $user) {
        upload(importXlsx($this->tmp, [mcqRow()]), $user)->assertForbidden();
    }
    expect(Question::count())->toBe(0);
});

it('merges extra attributes into every imported question', function () {
    $file = importXlsx($this->tmp, [mcqRow()]);
    $report = app(QuestionImporter::class)->import($file->getRealPath(), $this->course, $this->admin, ['created_at' => '2020-01-02 03:04:05']);
    expect($report->added)->toBe(1)->and($report->errors)->toBe([])
        ->and(Question::sole()->created_at->toDateTimeString())->toBe('2020-01-02 03:04:05');
});

it('shows the upload form and template link on the question list', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()
        ->assertSee(route('admin.questions.import.template'))
        ->assertSee(route('admin.courses.questions.import', $this->course))
        ->assertSeeText('Upload questions');
});

it('keeps number-like CSV cells exactly as written', function () {
    upload(importCsv($this->tmp, implode(',', IMPORT_HEADER)."\nMCQ,1.50,3.10,+5,1e3,-0,007,,A,,\nFILL_BLANK,Version ___,,,,,,,3.10,,\n"))
        ->assertSessionHas('status', '2 questions added.');

    [$mcq, $fill] = $this->course->questions()->with(['options', 'blankAnswers'])->get()->all();
    expect($mcq->text)->toBe('1.50')
        ->and($mcq->options->pluck('text')->all())->toBe(['3.10', '+5', '1e3', '-0', '007'])
        ->and($fill->blankAnswers->pluck('answer_text')->all())->toBe(['3.10']);
});

it('does not treat a backslash in a CSV as an escape that swallows the next rows', function () {
    upload(importCsv($this->tmp, implode(',', IMPORT_HEADER)."\nTRUE_FALSE,Q1,,,,,,,TRUE,,\"Root, on Windows, is C:\\\"\nTRUE_FALSE,Q2,,,,,,,TRUE,,\nTRUE_FALSE,Q3,,,,,,,FALSE,,\"ends \\\"\n"))
        ->assertSessionHas('status', '3 questions added.');

    expect($this->course->questions()->pluck('text')->all())->toBe(['Q1', 'Q2', 'Q3'])
        ->and($this->course->questions()->first()->explanation)->toBe('Root, on Windows, is C:\\');
});

it('reports formula cells instead of importing the formula text', function () {
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Questions');
    $sheet->fromArray([IMPORT_HEADER, mcqRow(), mcqRow()]);
    $sheet->setCellValue('C3', '=2*3');
    // Typed text that merely starts with "=" is not a formula.
    $sheet->setCellValueExplicit('D2', '=x', DataType::TYPE_STRING);
    (new Xlsx($book))->save($path = $this->tmp.'/formula.xlsx');

    upload(new UploadedFile($path, 'formula.xlsx', null, null, true));

    expect(Question::count())->toBe(0)
        ->and(importErrors())->toBe([['row' => 3, 'message' => 'Column option_a holds a formula; type the value instead.']]);
});

it('trims non-breaking spaces pasted from Word or the web', function () {
    $nbsp = "\u{00A0}";
    upload(importXlsx($this->tmp, [
        importRow(['type' => "TRUE_FALSE$nbsp", 'question' => "{$nbsp}Sky is blue$nbsp", 'correct' => "true$nbsp"]),
        mcqRow(['correct' => "{$nbsp}A,{$nbsp}B$nbsp"]),
    ]))->assertSessionHas('status', '2 questions added.');

    expect($this->course->questions()->first()->text)->toBe('Sky is blue');
});

it('recognises the format from the content, as real uploads have a temporary file name', function (string $kind) {
    $file = $kind === 'xlsx'
        ? importXlsx($this->tmp, [mcqRow()])
        : importCsv($this->tmp, implode(',', IMPORT_HEADER)."\nMCQ,Q,a,b,,,,,A,,\n");
    rename($file->getPathname(), $path = $this->tmp.'/php1A2B.tmp');

    upload(new UploadedFile($path, "questions.$kind", null, null, true))->assertSessionHas('status', '1 question added.');
})->with(['csv', 'xlsx']);

it('lets assigned faculty upload', function () {
    $faculty = User::factory()->faculty($this->course->department)->create();
    $this->course->faculty()->attach($faculty);

    upload(importXlsx($this->tmp, [mcqRow()]), $faculty)->assertSessionHas('status', '1 question added.');
    expect($this->course->questions()->count())->toBe(1);
});

it('continues after the course quiz questions, ignoring those of lesson quizzes', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);
    Question::factory()->create(['course_id' => $this->course->id, 'position' => 2]);
    Question::factory()->inLesson($lesson)->create(['position' => 9]);

    upload(importXlsx($this->tmp, [mcqRow(['question' => 'Imported?'])]))->assertSessionHas('status', '1 question added.');

    $imported = Question::where('text', 'Imported?')->sole();
    expect($imported->position)->toBe(3)->and($imported->lesson_id)->toBeNull();
});

it('continues after the lesson quiz questions when importing into a lesson', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);
    Question::factory()->create(['course_id' => $this->course->id, 'position' => 9]);
    Question::factory()->inLesson($lesson)->create(['position' => 2]);
    $file = importXlsx($this->tmp, [mcqRow(['question' => 'Imported?'])]);

    app(QuestionImporter::class)->import($file->getRealPath(), $this->course, $this->admin, ['lesson_id' => $lesson->id]);

    $imported = Question::where('text', 'Imported?')->sole();
    expect($imported->position)->toBe(3)->and($imported->lesson_id)->toBe($lesson->id);
});

function lessonUpload(Lesson $lesson, UploadedFile $file, ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->from(route('admin.lessons.quiz.edit', $lesson))
        ->post(route('admin.lessons.questions.import', $lesson), ['file' => $file]);
}

it('uploads into a lesson quiz, after its questions, leaving the course quiz alone', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);
    Question::factory()->create(['course_id' => $this->course->id, 'position' => 9]);
    Question::factory()->inLesson($lesson)->create(['position' => 2]);

    lessonUpload($lesson, importXlsx($this->tmp, [mcqRow(['question' => 'First']), mcqRow(['question' => 'Second'])]))
        ->assertRedirect(route('admin.lessons.quiz.edit', $lesson))->assertSessionHas('status', '2 questions added.');

    expect($lesson->questions()->whereIn('text', ['First', 'Second'])->pluck('position', 'text')->all())->toBe(['First' => 3, 'Second' => 4])
        ->and($this->course->questions()->count())->toBe(1);
    $log = AuditLog::where('action', 'questions.imported')->sole();
    expect($log->details)->toMatchArray(['count' => 2, 'course_id' => $this->course->id, 'lesson_id' => $lesson->id]);
});

it('saves nothing from a lesson upload with a bad row and shows the errors on the lesson page', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);

    lessonUpload($lesson, importXlsx($this->tmp, [mcqRow(), mcqRow(['correct' => 'E'])]))
        ->assertRedirect(route('admin.lessons.quiz.edit', $lesson))->assertSessionMissing('status');

    expect(Question::count())->toBe(0)->and(importErrors())->toHaveCount(1)->and(importErrors()[0]['row'])->toBe(3);
    $this->actingAs($this->admin)->withSession(['import_errors' => importErrors()])->get(route('admin.lessons.quiz.edit', $lesson))
        ->assertOk()->assertSeeText('Problem')->assertSeeText('E does not match a filled option');
});

it('shows the upload form on the lesson quiz page', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);

    $this->actingAs($this->admin)->get(route('admin.lessons.quiz.edit', $lesson))->assertOk()
        ->assertSee(route('admin.questions.import.template'))
        ->assertSee(route('admin.lessons.questions.import', $lesson))
        ->assertSeeText('Upload questions');
});

it('lets only those who may edit the course upload into a lesson quiz', function () {
    $lesson = Lesson::factory()->create(['course_id' => $this->course->id]);
    foreach ([
        User::factory()->faculty(Department::factory()->create())->create(),
        User::factory()->faculty($this->course->department)->create(),
        User::factory()->create(),
    ] as $user) {
        lessonUpload($lesson, importXlsx($this->tmp, [mcqRow()]), $user)->assertForbidden();
    }
    expect(Question::count())->toBe(0);

    $faculty = User::factory()->faculty($this->course->department)->create();
    $this->course->faculty()->attach($faculty);
    lessonUpload($lesson, importXlsx($this->tmp, [mcqRow()]), $faculty)->assertSessionHas('status', '1 question added.');
    expect($lesson->questions()->count())->toBe(1);
});
