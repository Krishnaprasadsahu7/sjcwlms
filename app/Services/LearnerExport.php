<?php

namespace App\Services;

use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams a learner report as an .xlsx file. Every cell is written as text, so nothing can run as a formula. */
class LearnerExport
{
    public static function download(Builder $rows, bool $withCourse, string $filename): StreamedResponse
    {
        $headers = array_merge(
            $withCourse ? ['Course'] : [],
            ['Student', 'Email', 'Roll number', 'Home department', 'Enrolled on', 'Lessons completed', 'Total lessons', 'Progress %', 'Status', 'Completed on', 'Last activity', 'Quiz status', 'Quiz marks', 'Quiz %', 'Certificate number'],
        );

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Learners');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        $line = 2;
        $rows->chunk(500, function ($chunk) use ($sheet, $withCourse, &$line) {
            foreach ($chunk as $enrollment) {
                /** @var Enrollment $enrollment */
                $values = array_merge(
                    $withCourse ? [$enrollment->course->title] : [],
                    [
                        $enrollment->user->name,
                        $enrollment->user->email,
                        $enrollment->user->roll_number ?? '',
                        $enrollment->user->department?->name ?? 'No home department',
                        $enrollment->enrolled_at?->format('Y-m-d') ?? '',
                        (string) (int) $enrollment->completed_count,
                        (string) (int) ($enrollment->course->lessons_count ?? 0),
                        (string) LearnerReport::percent($enrollment),
                        $enrollment->completed_lessons_at ? 'Completed' : 'In progress',
                        $enrollment->completed_lessons_at?->format('Y-m-d') ?? '',
                        $enrollment->last_activity_at ? Carbon::parse($enrollment->last_activity_at)->format('Y-m-d H:i') : '',
                        LearnerReport::quizStatus($enrollment),
                        $enrollment->passingAttempt ? $enrollment->passingAttempt->marks_obtained.'/'.$enrollment->passingAttempt->marks_total : '',
                        (string) (LearnerReport::bestPercent($enrollment) ?? ''),
                        LearnerReport::certificateLabel($enrollment) ?? '',
                    ],
                );
                foreach ($values as $column => $value) {
                    $sheet->setCellValueExplicit([$column + 1, $line], (string) $value, DataType::TYPE_STRING);
                }
                $line++;
            }
        });

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
