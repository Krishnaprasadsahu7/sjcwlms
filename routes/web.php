<?php

use App\Http\Controllers\Admin\AppearanceController;
use App\Http\Controllers\Admin\AppearancePreviewController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CertificateController;
use App\Http\Controllers\Admin\CertificateSignatureController;
use App\Http\Controllers\Admin\CertificateTemplateController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\CourseMarksController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\EnrollmentResetController;
use App\Http\Controllers\Admin\GradeBandController;
use App\Http\Controllers\Admin\LearnerController;
use App\Http\Controllers\Admin\LessonController;
use App\Http\Controllers\Admin\LessonQuizController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\QuestionImportController;
use App\Http\Controllers\Admin\QuizController;
use App\Http\Controllers\Admin\QuizResultController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\TemplateAssetController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\CoursePreviewController;
use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LessonNotesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\Student\CatalogueController;
use App\Http\Controllers\Student\CertificateController as StudentCertificateController;
use App\Http\Controllers\Student\EnrollmentController;
use App\Http\Controllers\Student\LessonPlayerController;
use App\Http\Controllers\Student\QuizAttemptController;
use App\Http\Controllers\ThemeCssController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// What a course contains and its free preview lessons, before logging in.
Route::get('/courses/{course:slug}', CoursePreviewController::class)->name('courses.preview');

// Live theme stylesheet: public, no session or cookies, outside every throttle; long-cached only for ?v=live version id&h=content hash.
Route::get('/theme.css', ThemeCssController::class)->withoutMiddleware('web')->name('theme.css');

// Appearance images (logos, favicon, login background, banners): public, no session or cookies, cached for a year (each upload is a new name).
Route::get('/branding/{file}', [BrandingAssetController::class, 'show'])->withoutMiddleware('web')
    ->where('file', BrandingAssetController::FILE_PATTERN)->name('branding.show');

// Course covers and department logos (public disk): no session or cookies, no storage:link; only the names the app writes.
Route::get('/media/{path}', PublicMediaController::class)->withoutMiddleware('web')
    ->where('path', '.*')->name('media.show');

// Public certificate verification: no login, noindex pages, 30 checks a minute per IP.
Route::middleware('throttle:verify')->group(function () {
    Route::get('/verify', [VerifyController::class, 'index'])->name('verify.index');
    // Any code reaches the controller, which shows "not found" for malformed ones.
    Route::get('/verify/{code}', [VerifyController::class, 'show'])->where('code', '.+')->name('verify.show');
});

Route::get('/dashboard', DashboardRedirectController::class)->middleware('auth')->name('dashboard');

Route::middleware(['auth', 'role:super_admin,dept_admin,faculty'])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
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
        Route::get('lessons/{lesson}/quiz', [LessonQuizController::class, 'edit'])->name('lessons.quiz.edit');
        Route::put('lessons/{lesson}/quiz', [LessonQuizController::class, 'update'])->name('lessons.quiz.update');
        Route::get('lessons/{lesson}/quiz/results', [QuizResultController::class, 'lesson'])->name('lessons.quiz.results');
        Route::post('lessons/{lesson}/quiz/reset/{enrollment}', [LessonQuizController::class, 'reset'])->name('lessons.quiz.reset');
        Route::get('lessons/{lesson}/questions/create', [QuestionController::class, 'createForLesson'])->name('lessons.questions.create');
        Route::post('lessons/{lesson}/questions', [QuestionController::class, 'storeForLesson'])->name('lessons.questions.store');
        Route::post('lessons/{lesson}/questions/reorder', [QuestionController::class, 'reorderForLesson'])->name('lessons.questions.reorder');
        Route::post('lessons/{lesson}/questions/import', [QuestionImportController::class, 'lesson'])->name('lessons.questions.import');
        Route::get('courses/{course}/quiz', [QuizController::class, 'edit'])->name('courses.quiz.edit');
        Route::put('courses/{course}/quiz', [QuizController::class, 'update'])->name('courses.quiz.update');
        Route::put('courses/{course}/quiz/final', [QuizController::class, 'updateRequired'])->name('courses.quiz.final');
        Route::get('courses/{course}/quiz/results', [QuizResultController::class, 'index'])->name('courses.quiz.results');
        Route::get('quiz-attempts/{attempt}', [QuizResultController::class, 'show'])->name('quiz-attempts.show');
        Route::post('questions/{question}/accept-answer', [QuizResultController::class, 'acceptAnswer'])->name('questions.accept-answer');
        Route::post('courses/{course}/questions/reorder', [QuestionController::class, 'reorder'])->name('courses.questions.reorder');
        Route::get('questions/import/template', [QuestionImportController::class, 'template'])->name('questions.import.template');
        Route::post('courses/{course}/questions/import', [QuestionImportController::class, 'course'])->name('courses.questions.import');
        Route::resource('courses.questions', QuestionController::class)->shallow()->except(['index', 'show']);
        Route::get('learners', [LearnerController::class, 'index'])->name('learners.index');
        Route::get('learners/export', [LearnerController::class, 'exportIndex'])->name('learners.export');
        Route::get('courses/{course}/learners', [LearnerController::class, 'course'])->name('courses.learners');
        Route::get('courses/{course}/learners/export', [LearnerController::class, 'exportCourse'])->name('courses.learners.export');
        Route::get('courses/{course}/marks', [CourseMarksController::class, 'marks'])->name('courses.marks');
        Route::get('courses/{course}/marks/export', [CourseMarksController::class, 'export'])->name('courses.marks.export');
        Route::get('courses/{course}/marks/{enrollment}', [CourseMarksController::class, 'student'])->whereNumber('enrollment')->name('courses.marks.student');
        Route::get('courses/{course}/analytics', [CourseMarksController::class, 'analytics'])->name('courses.analytics');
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
        Route::post('settings/test-email', [SettingsController::class, 'testEmail'])->name('settings.test-email');
        Route::post('settings/retry-failed-emails', [SettingsController::class, 'retryFailedEmails'])->name('settings.retry-failed-emails');
        Route::post('settings/principal-signature', [CertificateSignatureController::class, 'updatePrincipal'])->name('settings.principal-signature.update');
        Route::delete('settings/principal-signature', [CertificateSignatureController::class, 'destroyPrincipal'])->name('settings.principal-signature.destroy');
        // Appearance: super admin only (checked in the controllers and AppearanceRequest).
        Route::get('appearance', [AppearanceController::class, 'edit'])->name('appearance.edit');
        Route::put('appearance', [AppearanceController::class, 'update'])->name('appearance.update');
        Route::post('appearance/publish', [AppearanceController::class, 'publish'])->name('appearance.publish');
        Route::post('appearance/versions/{version}/restore', [AppearanceController::class, 'restore'])->name('appearance.restore');
        Route::post('appearance/reset', [AppearanceController::class, 'reset'])->name('appearance.reset');
        Route::post('appearance/presets', [AppearanceController::class, 'storePreset'])->name('appearance.presets.store');
        Route::delete('appearance/presets/{name}', [AppearanceController::class, 'destroyPreset'])->where('name', '.+')->name('appearance.presets.destroy');
        Route::post('appearance/assets', [BrandingAssetController::class, 'store'])->name('appearance.assets.store');
        Route::get('appearance/preview/{screen}', AppearancePreviewController::class)->whereIn('screen', AppearancePreviewController::SCREENS)->name('appearance.preview');
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        // Certificate design: authorised per department by CertificateTemplatePolicy.
        Route::get('certificates/templates', [CertificateTemplateController::class, 'index'])->name('templates.index');
        Route::post('certificates/templates', [CertificateTemplateController::class, 'store'])->name('templates.store');
        Route::get('certificates/templates/{template}/edit', [CertificateTemplateController::class, 'edit'])->name('templates.edit');
        Route::post('certificates/templates/{template}/versions', [CertificateTemplateController::class, 'storeVersion'])->name('templates.versions.store');
        Route::post('certificates/templates/{template}/preview', [CertificateTemplateController::class, 'preview'])->middleware('throttle:30,1')->name('templates.preview');
        Route::post('certificates/templates/{template}/restore', [CertificateTemplateController::class, 'restore'])->name('templates.restore');
        Route::post('certificates/templates/{template}/archive', [CertificateTemplateController::class, 'archive'])->name('templates.archive');
        Route::post('certificates/templates/{template}/unarchive', [CertificateTemplateController::class, 'unarchive'])->name('templates.unarchive');
        Route::post('certificates/templates/{template}/default', [CertificateTemplateController::class, 'makeDefault'])->name('templates.default');
        Route::post('certificates/assets', [TemplateAssetController::class, 'store'])->name('template-assets.store');
        Route::post('certificates/assets/logo', [TemplateAssetController::class, 'logo'])->name('template-assets.logo');
        Route::get('certificates/assets/{asset}', [TemplateAssetController::class, 'show'])->name('template-assets.show');
        Route::get('certificates/principal-signature', [CertificateSignatureController::class, 'showPrincipal'])->name('principal-signature.show');
        Route::post('certificates/departments/{department}/hod-signature', [CertificateSignatureController::class, 'updateHod'])->name('templates.hod-signature');
        // Issued certificates: viewing follows the learners pages; revoke, reissue and reset are for admins (CertificatePolicy).
        Route::get('certificates', [CertificateController::class, 'index'])->name('certificates.index');
        Route::get('certificates/{certificate}', [CertificateController::class, 'show'])->whereNumber('certificate')->name('certificates.show');
        Route::post('certificates/{certificate}/revoke', [CertificateController::class, 'revoke'])->name('certificates.revoke');
        Route::post('certificates/{certificate}/reissue', [CertificateController::class, 'reissue'])->name('certificates.reissue');
        Route::post('enrollments/{enrollment}/reset', EnrollmentResetController::class)->name('enrollments.reset');
        Route::get('departments/{department}/grade-bands', [GradeBandController::class, 'edit'])->name('grade-bands.edit');
        Route::put('departments/{department}/grade-bands', [GradeBandController::class, 'update'])->name('grade-bands.update');
    });

// The stored PDF for staff who may view the certificate (CertificatePolicy::view), revoked ones included.
Route::get('certificates/{certificate}/download', [CertificateController::class, 'download'])
    ->middleware(['auth', 'role:super_admin,dept_admin,faculty'])->name('certificates.download');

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
        Route::post('lessons/{lesson}/quiz', [QuizAttemptController::class, 'startLesson'])->name('lessons.quiz.start');
        Route::get('quiz/{attempt}', [QuizAttemptController::class, 'show'])->name('quiz.attempt');
        Route::post('quiz/{attempt}/save', [QuizAttemptController::class, 'save'])->middleware('throttle:quiz-save')->name('quiz.save');
        Route::post('quiz/{attempt}/submit', [QuizAttemptController::class, 'submit'])->name('quiz.submit');
        Route::get('quiz/{attempt}/result', [QuizAttemptController::class, 'result'])->name('quiz.result');
        Route::get('certificates', [StudentCertificateController::class, 'index'])->name('certificates.index');
        Route::get('certificates/{certificate}/download', [StudentCertificateController::class, 'download'])->name('certificates.download');
    });

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Shared by course staff and enrolled students; the controller decides who may download.
    Route::get('lessons/{lesson}/notes', LessonNotesController::class)->name('lessons.notes');
});

require __DIR__.'/auth.php';
