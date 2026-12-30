<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Quiz\CertificateScore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Quiz marks for one course: the marks sheet (best attempt per student and quiz), a student's report
 * card (every attempt) and course analytics. "Counts" means submitted and not cleared by an enrolment
 * reset or a lesson quiz reset; the best attempt is the highest share of the marks, ties to the earliest.
 */
final class CourseMarks
{
    /** @var Collection<int, Lesson> lessons that have a quiz, in course order */
    public readonly Collection $quizLessons;

    public readonly bool $hasFinal;

    /** @var array<int, int> lesson id => its number in the course (1, 2, …) */
    public readonly array $lessonNumbers;

    public function __construct(public readonly Course $course)
    {
        $this->quizLessons = $course->lessons()->whereHas('questions')->reorder('position')->orderBy('id')->get();
        $this->hasFinal = $course->questions()->exists();
        $this->lessonNumbers = $course->lessons()->reorder('position')->orderBy('id')->pluck('id')
            ->values()->mapWithKeys(fn ($id, $i) => [$id => $i + 1])->all();
    }

    /** The course's enrolments with their students and active certificate, filtered by a search. */
    public function enrollments(?string $search = null): Builder
    {
        $query = Enrollment::query()->where('course_id', $this->course->id)->with(['user', 'activeCertificate']);
        if ($search !== null && trim($search) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%';
            $query->whereHas('user', fn (Builder $u) => $u->where(fn (Builder $w) => $w
                ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('roll_number', 'like', $like)));
        }

        return $query->join('users', 'users.id', '=', 'enrollments.user_id')
            ->orderBy('users.name')->orderBy('enrollments.id')->select('enrollments.*');
    }

    /** Submitted attempts that count, for these enrolments (all of the course's when null). */
    public function countingAttempts(?Collection $enrollmentIds = null): Collection
    {
        $query = QuizAttempt::query()
            ->whereIn('enrollment_id', $enrollmentIds ?? Enrollment::where('course_id', $this->course->id)->select('id'))
            ->whereNotNull('submitted_at')
            ->afterReset()->afterLessonReset()
            ->orderBy('submitted_at')->orderBy('id');

        return $query->get(['id', 'enrollment_id', 'lesson_id', 'marks_obtained', 'marks_total', 'percent', 'passed', 'submitted_at', 'started_at']);
    }

    /**
     * One marks-sheet row per enrolment.
     *
     * @param  iterable<Enrollment>  $enrollments
     * @return array<int, array{lessons: array<int, ?QuizAttempt>, final: ?QuizAttempt, score: ?string, score_final: bool}>
     */
    public function rows(iterable $enrollments): array
    {
        $enrollments = collect($enrollments);
        $attempts = $this->countingAttempts($enrollments->pluck('id'))->groupBy('enrollment_id');

        $rows = [];
        foreach ($enrollments as $e) {
            $mine = $attempts->get($e->id, collect());
            $lessons = [];
            $lessonFractions = [];
            foreach ($this->quizLessons as $lesson) {
                $forLesson = $mine->where('lesson_id', $lesson->id);
                $lessons[$lesson->id] = self::best($forLesson);
                $bestPass = self::best($forLesson->where('passed', true));
                if ($bestPass !== null && ($f = CertificateScore::fraction($bestPass)) !== null) {
                    $lessonFractions[] = $f;
                }
            }
            $finals = $mine->whereNull('lesson_id');
            $firstFinalPass = $finals->where('passed', true)->first();

            $certificate = $e->activeCertificate;
            if ($certificate !== null) {
                $score = ($certificate->data_snapshot['score_marks'] ?? '') ?: null;
                $scoreFinal = true;
            } else {
                $s = CertificateScore::fromFractions($lessonFractions, $firstFinalPass !== null ? CertificateScore::fraction($firstFinalPass) : null);
                $score = $s ? $s->marks().' out of 100' : null;
                $scoreFinal = false;
            }

            $rows[$e->id] = ['lessons' => $lessons, 'final' => self::best($finals), 'score' => $score, 'score_final' => $scoreFinal];
        }

        return $rows;
    }

    /**
     * Every attempt of one student, grouped by lesson id (0 for the final quiz), with those cleared by a reset marked.
     *
     * @return array{attempts: Collection<int, Collection<int, QuizAttempt>>, counting: array<int, true>, completed: array<int, true>}
     */
    public function reportCard(Enrollment $e): array
    {
        $all = QuizAttempt::query()->where('enrollment_id', $e->id)->whereNotNull('submitted_at')
            ->orderBy('submitted_at')->orderBy('id')->get();
        $counting = array_fill_keys($this->countingAttempts(collect([$e->id]))->pluck('id')->all(), true);
        $completed = array_fill_keys(LessonProgress::where('enrollment_id', $e->id)->whereNotNull('completed_at')->pluck('lesson_id')->all(), true);

        return [
            'attempts' => $all->groupBy(fn (QuizAttempt $a) => (int) $a->lesson_id),
            'counting' => $counting,
            'completed' => $completed,
        ];
    }

    /** @return array<string, mixed> everything the analytics page shows */
    public function analytics(): array
    {
        $enrollments = Enrollment::where('course_id', $this->course->id);
        $certificates = Certificate::active()->where('course_id', $this->course->id)->get(['id', 'data_snapshot']);
        $percents = $certificates->map(fn (Certificate $c) => self::percentOf($c))->filter(fn ($p) => $p !== null)->values();

        $attempts = $this->countingAttempts();
        $quizzes = [];
        foreach ($this->quizLessons as $lesson) {
            $quizzes[] = ['label' => $lesson->title, 'lesson' => $lesson] + self::quizStats($attempts->where('lesson_id', $lesson->id));
        }
        if ($this->hasFinal) {
            $quizzes[] = ['label' => 'Final quiz', 'lesson' => null] + self::quizStats($attempts->whereNull('lesson_id'));
        }

        $completedByLesson = LessonProgress::query()->whereIn('enrollment_id', $enrollments->clone()->select('id'))
            ->whereNotNull('completed_at')->selectRaw('lesson_id, count(*) as n')->groupBy('lesson_id')->pluck('n', 'lesson_id');
        $passedByLesson = $attempts->where('passed', true)->whereNotNull('lesson_id')->groupBy('lesson_id')
            ->map(fn (Collection $a) => $a->pluck('enrollment_id')->unique()->count());
        $progress = $this->course->lessons()->reorder('position')->orderBy('id')->get()->map(fn (Lesson $l) => [
            'lesson' => $l,
            'completed' => (int) ($completedByLesson[$l->id] ?? 0),
            'quiz_passed' => $this->quizLessons->contains('id', $l->id) ? (int) ($passedByLesson[$l->id] ?? 0) : null,
        ]);

        return [
            'summary' => [
                'learners' => $enrollments->clone()->count(),
                'finished' => $enrollments->clone()->whereNotNull('completed_lessons_at')->count(),
                'passed' => $enrollments->clone()->whereNotNull('passed_at')->count(),
                'certificates' => $certificates->count(),
                'average_score' => $percents->isEmpty() ? null : (int) round($percents->avg()),
            ],
            'quizzes' => $quizzes,
            'progress' => $progress,
            'hardest' => $this->hardestQuestions($attempts),
            'spread' => self::spread($percents),
        ];
    }

    /** The highest share of the marks, ties to the earliest; null when there is none. */
    public static function best(Collection $attempts): ?QuizAttempt
    {
        return $attempts->filter(fn (QuizAttempt $a) => (int) $a->marks_total > 0)
            ->sort(fn (QuizAttempt $a, QuizAttempt $b) => [$b->marks_obtained * $a->marks_total, $a->submitted_at->getTimestamp(), $a->id]
                <=> [$a->marks_obtained * $b->marks_total, $b->submitted_at->getTimestamp(), $b->id])
            ->first();
    }

    /** @return array{attempted: int, passed: int, pass_rate: ?int, average: ?int, attempts_to_pass: ?float} */
    private static function quizStats(Collection $attempts): array
    {
        $byStudent = $attempts->groupBy('enrollment_id');
        $passed = $byStudent->filter(fn (Collection $a) => $a->contains('passed', true));
        $bests = $byStudent->map(fn (Collection $a) => self::best($a))->filter();
        $toPass = $passed->map(fn (Collection $a) => $a->values()->search(fn (QuizAttempt $x) => $x->passed) + 1);

        return [
            'attempted' => $byStudent->count(),
            'passed' => $passed->count(),
            'pass_rate' => $byStudent->isEmpty() ? null : (int) round(100 * $passed->count() / $byStudent->count()),
            'average' => $bests->isEmpty() ? null : (int) round($bests->avg(fn (QuizAttempt $a) => 100 * $a->marks_obtained / $a->marks_total)),
            'attempts_to_pass' => $toPass->isEmpty() ? null : round($toPass->avg(), 1),
        ];
    }

    /** @return Collection<int, array{question: string, quiz: string, answered: int, wrong: int, wrong_rate: int}> */
    private function hardestQuestions(Collection $attempts): Collection
    {
        if ($attempts->isEmpty()) {
            return collect();
        }
        $quizOf = $attempts->pluck('lesson_id', 'id');
        $stats = collect();
        foreach ($attempts->pluck('id')->chunk(1000) as $ids) {
            $rows = QuizAnswer::query()->whereIn('quiz_attempt_id', $ids)->whereNotNull('is_correct')
                ->get(['quiz_attempt_id', 'question_id', 'is_correct']);
            foreach ($rows as $r) {
                $s = $stats->get($r->question_id, ['answered' => 0, 'wrong' => 0, 'lesson_id' => $quizOf[$r->quiz_attempt_id] ?? null]);
                $s['answered']++;
                $s['wrong'] += $r->is_correct ? 0 : 1;
                $stats->put($r->question_id, $s);
            }
        }

        $top = $stats->filter(fn ($s) => $s['answered'] >= 3 && $s['wrong'] > 0)
            ->sortByDesc(fn ($s, $id) => [$s['wrong'] / $s['answered'], $s['answered']])->take(10);
        $texts = Question::query()->whereIn('id', $top->keys())->pluck('text', 'id');
        $titles = $this->quizLessons->pluck('title', 'id');

        return $top->map(fn ($s, $id) => [
            'question' => (string) ($texts[$id] ?? 'A question that has since been deleted'),
            'quiz' => $s['lesson_id'] ? (string) ($titles[$s['lesson_id']] ?? 'Lesson quiz') : 'Final quiz',
            'answered' => $s['answered'],
            'wrong' => $s['wrong'],
            'wrong_rate' => (int) round(100 * $s['wrong'] / $s['answered']),
        ])->values();
    }

    /** @return array<string, int> certificates per score band, lowest first */
    private static function spread(Collection $percents): array
    {
        $bands = ['Below 50' => 0, '50–59' => 0, '60–69' => 0, '70–79' => 0, '80–89' => 0, '90–100' => 0];
        foreach ($percents as $p) {
            $key = match (true) {
                $p < 50 => 'Below 50',
                $p < 60 => '50–59',
                $p < 70 => '60–69',
                $p < 80 => '70–79',
                $p < 90 => '80–89',
                default => '90–100',
            };
            $bands[$key]++;
        }

        return $bands;
    }

    /** A certificate's stored percent ("78%"), or null when it has no score. */
    private static function percentOf(Certificate $c): ?int
    {
        $p = (string) ($c->data_snapshot['score_percent'] ?? '');

        return preg_match('/^(\d+)%$/', $p, $m) ? (int) $m[1] : null;
    }
}
