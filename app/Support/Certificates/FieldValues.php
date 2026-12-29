<?php

namespace App\Support\Certificates;

use App\Models\Enrollment;
use App\Models\QuizAttempt;
use Carbon\CarbonInterface;

/**
 * The text of each certificate field (TemplateElements::FIELDS) for one enrolment,
 * or for the sample student shown in template previews.
 */
final class FieldValues
{
    public const DATE_FORMAT = 'j F Y';

    /**
     * @return array<string, string> keyed by FieldKey
     */
    public static function forEnrollment(Enrollment $enrollment, QuizAttempt $passing, CarbonInterface $issuedAt, string $number): array
    {
        $user = $enrollment->user;
        $course = $enrollment->course;
        $seconds = (int) $course->lessons()->sum('video_duration_seconds');

        return [
            'student_name' => (string) $user->name,
            'roll_number' => (string) ($user->roll_number ?? ''),
            'student_department' => (string) ($user->department?->name ?? ''),
            'course_title' => (string) $course->title,
            'course_department' => (string) $course->department->name,
            'score_marks' => $passing->marks_obtained.' out of '.$passing->marks_total,
            'score_percent' => $passing->percent.'%',
            'grade' => $course->department->gradeFor((int) $passing->percent) ?? '',
            'issue_date' => self::date($issuedAt),
            'completion_date' => $passing->submitted_at !== null ? self::date($passing->submitted_at) : '',
            'certificate_number' => $number,
            'course_duration' => self::duration($seconds),
        ];
    }

    /**
     * @return array<string, string> keyed by FieldKey
     */
    public static function sample(): array
    {
        $today = self::date(now());

        return array_map('strval', config('certificates.sample')) + [
            'issue_date' => $today,
            'completion_date' => $today,
        ];
    }

    /**
     * Replace each {key} of a known field with its value; unknown placeholders stay as they are.
     *
     * @param  array<string, string>  $values
     */
    public static function fill(string $sentence, array $values): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($values) {
            return in_array($m[1], TemplateElements::FIELDS, true) && array_key_exists($m[1], $values)
                ? (string) $values[$m[1]]
                : $m[0];
        }, $sentence);
    }

    /** A date as printed on certificates, in the certificate timezone (stored times are UTC). */
    public static function date(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(config('certificates.timezone'))->format(self::DATE_FORMAT);
    }

    /** Whole minutes as "N h M min", or "M min" under an hour. */
    public static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);

        return $minutes < 60
            ? $minutes.' min'
            : intdiv($minutes, 60).' h '.($minutes % 60).' min';
    }
}
