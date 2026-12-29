<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A consistent issued certificate: the department is the course's, and the quiz attempt is a
 * passing attempt of the user's enrolment in the course. The PDF file itself is not written.
 *
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'course_id' => Course::factory(),
            'department_id' => fn (array $a) => Course::findOrFail($a['course_id'])->department_id,
            'template_version_id' => fn (array $a) => CertificateTemplate::factory()->withVersion()
                ->create(['department_id' => $a['department_id']])->latestVersion->id,
            'quiz_attempt_id' => fn (array $a) => $this->passingAttempt($a['user_id'], $a['course_id'])->id,
            'enrollment_id' => fn (array $a) => $a['quiz_attempt_id'] !== null
                ? QuizAttempt::findOrFail($a['quiz_attempt_id'])->enrollment_id
                : $this->enrollment($a['user_id'], $a['course_id'])->id,
            'number' => 'TEST-2026-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'verify_code' => Str::random(12),
            'data_snapshot' => fn (array $a) => $this->snapshot($a),
            'pdf_path' => 'certificates/2026/'.Str::uuid().'.pdf',
            'issued_at' => now(),
        ];
    }

    public function revoked(string $reason = 'Issued in error'): static
    {
        return $this->state(fn () => ['revoked_at' => now(), 'revoke_reason' => $reason]);
    }

    /** A certificate of a course completed without a final quiz: no quiz attempt, no score. */
    public function withoutQuizAttempt(): static
    {
        return $this->state(fn () => ['quiz_attempt_id' => null]);
    }

    /** The user's enrolment in the course, created passed when missing. */
    private function enrollment(int $userId, int $courseId): Enrollment
    {
        return Enrollment::firstOrCreate(
            ['user_id' => $userId, 'course_id' => $courseId],
            ['enrolled_at' => now()->subDays(2), 'completed_lessons_at' => now()->subDay(), 'passed_at' => now()],
        );
    }

    /** The enrolment's first passing attempt, creating the enrolment and a passing attempt when missing. */
    private function passingAttempt(int $userId, int $courseId): QuizAttempt
    {
        $enrollment = $this->enrollment($userId, $courseId);

        return $enrollment->firstPassingAttempt() ?? QuizAttempt::factory()->for($enrollment)->create([
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now(),
            'marks_obtained' => 18,
            'marks_total' => 20,
            'percent' => 90,
            'passed' => true,
        ]);
    }

    /**
     * Every FieldKey value plus student_email, as the issuer stores them.
     *
     * @param  array<string, mixed>  $a
     * @return array<string, string>
     */
    private function snapshot(array $a): array
    {
        $user = User::with('department')->findOrFail($a['user_id']);
        $course = Course::with('department')->findOrFail($a['course_id']);
        $attempt = $a['quiz_attempt_id'] !== null ? QuizAttempt::findOrFail($a['quiz_attempt_id']) : null;
        $date = fn ($d) => $d->format('j F Y');

        return [
            'student_name' => $user->name,
            'roll_number' => (string) $user->roll_number,
            'student_department' => (string) $user->department?->name,
            'course_title' => $course->title,
            'course_department' => $course->department->name,
            'score_marks' => $attempt ? $attempt->marks_obtained.'/'.$attempt->marks_total : '',
            'score_percent' => $attempt ? $attempt->percent.'%' : '',
            'grade' => '',
            'issue_date' => $date(now()),
            'completion_date' => $date($attempt?->submitted_at ?? now()),
            'certificate_number' => $a['number'],
            'course_duration' => '1 h 30 min',
            'student_email' => $user->email,
        ];
    }
}
