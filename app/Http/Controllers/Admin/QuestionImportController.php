<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuestionImportRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\Quiz\ImportReport;
use App\Services\Quiz\QuestionImporter;
use App\Services\Quiz\QuestionTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionImportController extends Controller
{
    public function template(QuestionTemplate $template): StreamedResponse
    {
        return response()->streamDownload(
            fn () => (new Xlsx($template->build()))->save('php://output'),
            'quiz-questions-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function course(QuestionImportRequest $request, Course $course, QuestionImporter $importer): RedirectResponse
    {
        $report = $importer->import($request->file('file')->getRealPath(), $course, $request->user());

        return $this->done($report, redirect()->route('admin.courses.quiz.edit', $course));
    }

    public function lesson(QuestionImportRequest $request, Lesson $lesson, QuestionImporter $importer): RedirectResponse
    {
        $report = $importer->import($request->file('file')->getRealPath(), $lesson->course, $request->user(), ['lesson_id' => $lesson->id]);

        return $this->done($report, redirect()->route('admin.lessons.quiz.edit', $lesson));
    }

    private function done(ImportReport $report, RedirectResponse $back): RedirectResponse
    {
        return $report->errors === []
            ? $back->with('status', $report->added.' '.Str::plural('question', $report->added).' added.')
            : $back->with('import_errors', $report->errors);
    }
}
