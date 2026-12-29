<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class LessonController extends Controller
{
    public function create(Course $course): View
    {
        Gate::authorize('update', $course);

        return view('admin.lessons.create', ['course' => $course]);
    }

    public function store(LessonRequest $request, Course $course): RedirectResponse
    {
        $lesson = new Lesson(['course_id' => $course->id]);
        $lesson->position = ((int) $course->lessons()->max('position')) + 1;
        // The first lesson of a course is a free preview unless the teacher unticks it.
        $lesson->is_preview = ! $course->lessons()->exists();
        $files = $this->fillLesson($lesson, $request);
        try {
            $lesson->save();
        } catch (\Throwable $e) {
            $this->discard($files['new']);
            throw $e;
        }
        Audit::log('lesson.created', $lesson, ['course_id' => $course->id, 'title' => $lesson->title, 'is_preview' => $lesson->is_preview]);

        return redirect()->route('admin.courses.edit', $course)->with('status', 'Lesson added.');
    }

    public function edit(Lesson $lesson): View
    {
        Gate::authorize('update', $lesson->course);

        return view('admin.lessons.edit', ['lesson' => $lesson, 'course' => $lesson->course, 'quizCount' => $lesson->questions()->count()]);
    }

    public function update(LessonRequest $request, Lesson $lesson): RedirectResponse
    {
        $oldVideo = $lesson->youtube_video_id;
        $files = $this->fillLesson($lesson, $request);
        $videoChanged = $lesson->youtube_video_id !== $oldVideo;
        try {
            DB::transaction(function () use ($lesson, $videoChanged) {
                $lesson->save();
                if ($videoChanged) {
                    // Unfinished progress was measured against the old video; completed rows stay completed.
                    $lesson->progress()->whereNull('completed_at')->update([
                        'watched_intervals' => null, 'watched_seconds' => 0, 'percent_watched' => 0,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $this->discard($files['new']);
            throw $e;
        }
        // Only after the commit is the old file safe to remove.
        $this->discard($files['old']);
        Audit::log('lesson.updated', $lesson, ['course_id' => $lesson->course_id, 'video_changed' => $videoChanged, 'is_preview' => $lesson->is_preview]);

        $redirect = redirect()->route('admin.courses.edit', $lesson->course_id)->with('status', 'Lesson updated.');

        return $request->videoWarning ? $redirect->with('warning', $request->videoWarning) : $redirect;
    }

    public function destroy(Lesson $lesson): RedirectResponse
    {
        Gate::authorize('update', $lesson->course);
        $courseId = $lesson->course_id;
        $pdf = $lesson->notes_pdf_path;
        $title = $lesson->title;
        $lesson->delete();
        if ($pdf) {
            Storage::disk('local')->delete($pdf);
        }
        Audit::log('lesson.deleted', null, ['course_id' => $courseId, 'title' => $title]);

        return redirect()->route('admin.courses.edit', $courseId)->with('status', 'Lesson deleted.');
    }

    public function reorder(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $raw = $request->input('lesson_ids');
        $ids = is_array($raw) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $raw) : [];
        $current = $course->lessons()->pluck('id')->map(fn ($v) => (string) $v)->all();
        $a = $ids;
        $b = $current;
        sort($a);
        sort($b);
        if ($a !== $b) {
            abort(422, 'The lesson list does not match this course.');
        }
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                Lesson::whereKey($id)->update(['position' => $i + 1]);
            }
        });
        Audit::log('lesson.reordered', $course);

        return redirect()->route('admin.courses.edit', $course)->with('status', 'Lesson order saved.');
    }

    private function discard(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** @return array{new: ?string, old: ?string} the PDF just stored, and the replaced one to delete after saving */
    private function fillLesson(Lesson $lesson, LessonRequest $request): array
    {
        $lesson->title = $request->validated('title');
        $lesson->notes_text = $request->validated('notes_text');
        if ($request->has('is_preview')) {
            $lesson->is_preview = $request->boolean('is_preview');
        }

        if ($request->videoId === null) {
            $lesson->youtube_video_id = null;
            $lesson->video_title = null;
            $lesson->video_thumbnail = null;
            $lesson->video_duration_seconds = null;
        } else {
            $lesson->youtube_video_id = $request->videoId;
            if ($request->videoInfo) {
                $lesson->video_title = $request->videoInfo->title;
                $lesson->video_thumbnail = $request->videoInfo->thumbnailUrl;
                $lesson->video_status = 'ok';
                $lesson->video_checked_at = now();
            }
            $lesson->video_duration_seconds = $request->videoDuration;
        }

        $old = $lesson->notes_pdf_path;
        $new = null;
        if ($request->hasFile('notes_pdf')) {
            $new = $request->file('notes_pdf')->store('lessons/pdfs', 'local');
            $lesson->notes_pdf_path = $new;
        } elseif ($request->boolean('remove_pdf')) {
            $lesson->notes_pdf_path = null;
        }

        return ['new' => $new, 'old' => $old && $old !== $lesson->notes_pdf_path ? $old : null];
    }
}
