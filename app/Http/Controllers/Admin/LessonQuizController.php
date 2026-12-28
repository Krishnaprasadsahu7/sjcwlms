<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonQuizSettingsRequest;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Quiz\QuizAttempts;
use App\Services\WatchTracker;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** A lesson's quiz: course editors manage its questions and settings; the two switches are for department admins. */
class LessonQuizController extends Controller
{
    /** Certificates issued at most per rules change; the page heal loops issue the rest. */
    private const HEAL_LIMIT = 5;

    public function edit(Lesson $lesson): View
    {
        $course = $lesson->course;
        Gate::authorize('update', $course);
        $course->load('department');

        return view('admin.lessons.quiz', [
            'course' => $course,
            'lesson' => $lesson,
            'questions' => $lesson->questions()->with(['options', 'blankAnswers'])->get(),
        ]);
    }

    public function update(LessonQuizSettingsRequest $request, Lesson $lesson): RedirectResponse
    {
        return $this->save($lesson, $request->settings(), 'lesson_quiz.settings_updated', 'Quiz settings saved.');
    }

    public function updateRules(Request $request, Lesson $lesson): RedirectResponse
    {
        // Before validation, so anyone else is refused whatever they post.
        Gate::authorize('manageQuizRules', $lesson->course);
        $data = $request->validate([
            'quiz_gates_next' => ['required', 'boolean'],
            'quiz_required_for_certificate' => ['required', 'boolean'],
        ]);

        $before = $lesson->only(['quiz_gates_next', 'quiz_required_for_certificate']);
        $response = $this->save($lesson, array_map(fn ($v) => (bool) $v, $data), 'lesson_quiz.rules_changed', 'Quiz rules saved.');

        // A switch turned off may release students it was holding back: give them what they are now owed.
        $gateOff = $before['quiz_gates_next'] && ! $lesson->quiz_gates_next;
        $certificateOff = $before['quiz_required_for_certificate'] && ! $lesson->quiz_required_for_certificate;
        if ($gateOff || $certificateOff) {
            $this->catchUp($lesson->course);
        }

        return $response;
    }

    public function reset(Request $request, Lesson $lesson, Enrollment $enrollment, QuizAttempts $attempts): RedirectResponse
    {
        Gate::authorize('resetLessonQuiz', $lesson->course);
        abort_unless((int) $enrollment->course_id === (int) $lesson->course_id, 404);

        $attempts->resetLessonQuiz($enrollment, $lesson, $request->user(), now());

        return redirect()->route('admin.lessons.quiz.results', [$lesson, 'tab' => 'students'])
            ->with('status', "The lesson quiz was reset for {$enrollment->user->name}. They can try it again.");
    }

    /**
     * For the course's enrolments only: stamp completion where every lesson is done and the gates now
     * allow it, then issue up to HEAL_LIMIT certificates the issuer now finds eligible. Issued certificates are untouched.
     */
    private function catchUp(Course $course): void
    {
        $lessonIds = $course->lessons()->pluck('id');
        if ($lessonIds->isNotEmpty()) {
            $tracker = app(WatchTracker::class);
            // Pre-filter: only enrolments with every current lesson complete can be stamped.
            Enrollment::query()->where('course_id', $course->id)->whereNull('completed_lessons_at')
                ->has('progress', '>=', $lessonIds->count(), 'and', fn ($p) => $p->whereNotNull('completed_at')->whereIn('lesson_id', $lessonIds))
                ->orderBy('id')->each(fn (Enrollment $e) => $tracker->refreshCourseCompletion($e));
        }

        // Same pattern as the page heal loops: a few per request, stopping at the first refusal;
        // those pages issue the rest, so the rules request never renders a whole backlog.
        if ($course->effectiveTemplate()?->latestVersion()->exists() !== true) {
            return;
        }
        $issuer = app(CertificateIssuer::class);
        $candidates = Enrollment::query()->where('course_id', $course->id)->awaitingCertificate()
            ->orderBy('id')->limit(self::HEAL_LIMIT)->get();
        foreach ($candidates as $enrollment) {
            if ($issuer->issueIfEligible($enrollment) === null) {
                break;
            }
        }
    }

    /** @param  array<string, mixed>  $values  lesson columns */
    private function save(Lesson $lesson, array $values, string $action, string $message): RedirectResponse
    {
        $lesson->fill($values);
        $new = $lesson->getDirty();
        if ($new !== []) {
            $keys = array_keys($new);
            $old = array_combine($keys, array_map(fn ($k) => $lesson->getOriginal($k), $keys));
            $new = array_combine($keys, array_map(fn ($k) => $lesson->getAttribute($k), $keys));
            $lesson->save();
            Audit::log($action, $lesson, ['course_id' => $lesson->course_id, 'old' => $old, 'new' => $new]);
        }

        return redirect()->route('admin.lessons.quiz.edit', $lesson)
            ->with('status', $new === [] ? 'No changes to save.' : $message);
    }
}
