<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\CourseMarks;
use App\Services\Quiz\QuizAttempts;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The marks sheet, a student's report card and the analytics of one course (who may see them: viewLearners). */
class CourseMarksController extends Controller
{
    public function marks(Request $request, Course $course): View
    {
        $marks = $this->prepare($course);
        $search = $this->search($request);
        $enrollments = $marks->enrollments($search)->paginate(50)->withQueryString();

        return view('admin.marks.sheet', [
            'course' => $course,
            'marks' => $marks,
            'enrollments' => $enrollments,
            'rows' => $marks->rows($enrollments->items()),
            'search' => $search,
        ]);
    }

    public function export(Request $request, Course $course): StreamedResponse
    {
        $marks = $this->prepare($course);
        $search = $this->search($request);
        Audit::log('marks.exported', $course, array_filter(['q' => $search]));

        $headers = array_merge(['Student', 'Roll number', 'Email'], $marks->quizLessons->pluck('title')->all(),
            $marks->hasFinal ? ['Final quiz'] : [], ['Certificate score', 'Certificate']);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Marks');
        foreach ($headers as $i => $h) {
            $sheet->setCellValueExplicit([$i + 1, 1], (string) $h, DataType::TYPE_STRING);
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        $line = 2;
        $marks->enrollments($search)->chunk(200, function ($chunk) use ($marks, $sheet, &$line) {
            $rows = $marks->rows($chunk);
            foreach ($chunk as $e) {
                $row = $rows[$e->id];
                $values = [$e->user->name, $e->user->roll_number ?? '', $e->user->email];
                foreach ($marks->quizLessons as $lesson) {
                    $values[] = self::cell($row['lessons'][$lesson->id]);
                }
                if ($marks->hasFinal) {
                    $values[] = self::cell($row['final']);
                }
                $values[] = $row['score'] ? $row['score'].($row['score_final'] ? '' : ' (so far)') : '';
                $c = $e->activeCertificate;
                $values[] = $c ? $c->number.' (issued '.$c->issued_at?->format('Y-m-d').')' : 'Not yet';
                foreach ($values as $i => $v) {
                    $sheet->setCellValueExplicit([$i + 1, $line], (string) $v, DataType::TYPE_STRING);
                }
                $line++;
            }
        });
        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'),
            'marks-'.$course->slug.'-'.now()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function student(Course $course, Enrollment $enrollment): View
    {
        abort_unless($enrollment->course_id === $course->id, 404);
        $marks = $this->prepare($course);
        $enrollment->load(['user.department', 'activeCertificate']);

        return view('admin.marks.student', [
            'course' => $course,
            'marks' => $marks,
            'enrollment' => $enrollment,
            'lessons' => $course->lessons()->reorder('position')->orderBy('id')->get(),
            'card' => $marks->reportCard($enrollment),
            'row' => $marks->rows([$enrollment])[$enrollment->id],
        ]);
    }

    public function analytics(Course $course): View
    {
        $marks = $this->prepare($course);

        return view('admin.marks.analytics', ['course' => $course, 'marks' => $marks, 'data' => $marks->analytics()]);
    }

    private function prepare(Course $course): CourseMarks
    {
        Gate::authorize('viewLearners', $course);
        // Abandoned timed attempts are graded first, as on the learners page.
        app(QuizAttempts::class)->finalizeExpiredForCourse($course, now());

        return new CourseMarks($course->load('department'));
    }

    private function search(Request $request): ?string
    {
        return $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;
    }

    /** "8/10 (80%)", with "not passed" when the best attempt did not pass; blank when not attempted. */
    private static function cell(?\App\Models\QuizAttempt $a): string
    {
        return $a === null ? '' : $a->marks_obtained.'/'.$a->marks_total.' ('.$a->percent.'%)'.($a->passed ? '' : ' not passed');
    }
}
