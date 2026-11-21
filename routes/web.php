<?php

use App\Enums\Role;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\LearnerController;
use App\Http\Controllers\Admin\LessonController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\QuizController;
use App\Http\Controllers\Admin\QuizResultController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\LessonNotesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Student\CatalogueController;
use App\Http\Controllers\Student\EnrollmentController;
use App\Http\Controllers\Student\LessonPlayerController;
use App\Http\Controllers\Student\QuizAttemptController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return redirect(auth()->user()->role === Role::Student ? '/student' : '/admin');
})->middleware('auth')->name('dashboard');

Route::middleware(['auth', 'role:super_admin,dept_admin,faculty'])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::view('/', 'admin.dashboard')->name('dashboard');
        Route::resource('departments', DepartmentController::class)->except(['show', 'destroy']);
        Route::post('departments/{department}/deactivate', [DepartmentController::class, 'deactivate'])->name('departments.deactivate');
        Route::post('departments/{department}/activate', [DepartmentController::class, 'activate'])->name('departments.activate');
        Route::resource('staff', StaffController::class)->parameters(['staff' => 'user'])->except(['show', 'destroy']);
        Route::post('staff/{user}/disable', [StaffController::class, 'disable'])->name('staff.disable');
        Route::post('staff/{user}/enable', [StaffController::class, 'enable'])->name('staff.enable');
        Route::resource('courses', CourseController::class)->except(['show', 'destroy']);
        Route::post('courses/{course}/publish', [CourseController::class, 'publish'])->name('courses.publish');
        Route::post('courses/{course}/archive', [CourseController::class, 'archive'])->name('courses.archive');
        Route::post('courses/{course}/unarchive', [CourseController::class, 'unarchive'])->name('courses.unarchive');
        Route::put('courses/{course}/faculty', [CourseController::class, 'faculty'])->name('courses.faculty');
        Route::post('courses/{course}/lessons/reorder', [LessonController::class, 'reorder'])->name('courses.lessons.reorder');
        Route::resource('courses.lessons', LessonController::class)->shallow()->except(['index', 'show']);
        Route::get('courses/{course}/quiz', [QuizController::class, 'edit'])->name('courses.quiz.edit');
        Route::put('courses/{course}/quiz', [QuizController::class, 'update'])->name('courses.quiz.update');
        Route::get('courses/{course}/quiz/results', [QuizResultController::class, 'index'])->name('courses.quiz.results');
        Route::get('quiz-attempts/{attempt}', [QuizResultController::class, 'show'])->name('quiz-attempts.show');
        Route::post('questions/{question}/accept-answer', [QuizResultController::class, 'acceptAnswer'])->name('questions.accept-answer');
        Route::post('courses/{course}/questions/reorder', [QuestionController::class, 'reorder'])->name('courses.questions.reorder');
        Route::resource('courses.questions', QuestionController::class)->shallow()->except(['index', 'show']);
        Route::get('learners', [LearnerController::class, 'index'])->name('learners.index');
        Route::get('learners/export', [LearnerController::class, 'exportIndex'])->name('learners.export');
        Route::get('courses/{course}/learners', [LearnerController::class, 'course'])->name('courses.learners');
        Route::get('courses/{course}/learners/export', [LearnerController::class, 'exportCourse'])->name('courses.learners.export');
        Route::get('students', [StudentController::class, 'index'])->name('students.index');
        Route::get('students/import', [StudentImportController::class, 'form'])->name('students.import.form');
        Route::post('students/import', [StudentImportController::class, 'import'])->name('students.import');
        Route::get('students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
        Route::get('students/{user}/edit', [StudentController::class, 'edit'])->name('students.edit');
        Route::put('students/{user}', [StudentController::class, 'update'])->name('students.update');
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals/{user}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{user}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
    });

Route::middleware(['auth', 'role:student'])
    ->prefix('student')->name('student.')->group(function () {
        Route::view('/', 'student.dashboard')->name('dashboard');
        Route::get('catalogue', [CatalogueController::class, 'index'])->name('catalogue');
        Route::get('courses', [EnrollmentController::class, 'index'])->name('courses.index');
        Route::get('courses/{course:slug}', [EnrollmentController::class, 'show'])->name('courses.show');
        Route::post('courses/{course:slug}/enroll', [EnrollmentController::class, 'store'])->name('courses.enroll');
        Route::get('lessons/{lesson}', [LessonPlayerController::class, 'show'])->name('lessons.show');
        Route::post('lessons/{lesson}/progress', [LessonPlayerController::class, 'progress'])->middleware('throttle:heartbeat')->name('lessons.progress');
        Route::post('lessons/{lesson}/read', [LessonPlayerController::class, 'read'])->name('lessons.read');
        Route::post('courses/{course:slug}/quiz', [QuizAttemptController::class, 'start'])->name('quiz.start');
        Route::get('quiz/{attempt}', [QuizAttemptController::class, 'show'])->name('quiz.attempt');
        Route::post('quiz/{attempt}/save', [QuizAttemptController::class, 'save'])->middleware('throttle:quiz-save')->name('quiz.save');
        Route::post('quiz/{attempt}/submit', [QuizAttemptController::class, 'submit'])->name('quiz.submit');
        Route::get('quiz/{attempt}/result', [QuizAttemptController::class, 'result'])->name('quiz.result');
    });

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Shared by course staff and enrolled students; the controller decides who may download.
    Route::get('lessons/{lesson}/notes', LessonNotesController::class)->name('lessons.notes');
});

require __DIR__.'/auth.php';
