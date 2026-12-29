<?php

namespace App\Models;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\ShowAnswers;
use App\Services\PublicCatalogue;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $fillable = [
        'department_id',
        'title',
        'slug',
        'description',
        'cover_path',
        'status',
        'starts_on',
        'ends_on',
        'watch_percent',
        'template_id',
        'pass_percent',
        'questions_per_attempt',
        'shuffle',
        'time_limit_minutes',
        'max_attempts',
        'cooldown_hours',
        'show_answers',
    ];

    /** A new course needs its final quiz, as the column's default says, before it is first saved too. */
    protected $attributes = [
        'final_quiz_required' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (Course $course) {
            if (blank($course->slug)) {
                $course->slug = Str::slug($course->title).'-'.Str::lower(Str::random(6));
            }
        });

        // The home page must not go on showing an archived or renamed course from its cache.
        static::saved(fn () => PublicCatalogue::forget());
        static::deleted(fn () => PublicCatalogue::forget());

        // The first publication only: archiving and publishing again keeps the date, so the course is not "new" twice.
        static::saving(function (Course $course) {
            if ($course->published_at === null && $course->status === CourseStatus::Published && $course->isDirty('status')) {
                $course->published_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
            'published_at' => 'datetime',
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'watch_percent' => 'integer',
            'pass_percent' => 'integer',
            'shuffle' => 'boolean',
            'final_quiz_required' => 'boolean',
            'show_answers' => ShowAnswers::class,
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function faculty(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_faculty')->withTimestamps();
    }

    public function lessons(): HasMany
    {
        // id breaks ties, as LessonGates orders lessons by (position, id).
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** The course quiz's questions only; lesson quiz questions are on Lesson::questions(). */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->whereNull('lesson_id')->orderBy('position');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }

    /** The course's own template, else the department default; archived templates are skipped. */
    public function effectiveTemplate(): ?CertificateTemplate
    {
        $own = $this->template;
        if ($own !== null && ! $own->is_archived) {
            return $own;
        }
        $default = $this->department->defaultTemplate;

        return $default !== null && ! $default->is_archived ? $default : null;
    }

    /**
     * Whether students must pass the final (course) quiz to complete the course. When not, the
     * lessons (and the lesson quizzes the certificate needs) complete it. Set by department admins.
     */
    public function requiresFinalQuiz(): bool
    {
        return $this->final_quiz_required !== false;
    }

    public function passPercent(): int
    {
        return $this->pass_percent ?? $this->department->default_pass_percent;
    }

    public function requiredWatchPercent(): int
    {
        return $this->watch_percent ?? $this->department->default_watch_percent;
    }

    /*
     * The start and end dates are calendar days in the college's time zone (lms.schedule_timezone),
     * while the app's clock is UTC. A course without a date has always started and never ends.
     */

    /** 00:00 on the start date, as a UTC instant; null without a start date. */
    public function startsAt(): ?CarbonImmutable
    {
        return $this->starts_on === null ? null : CarbonImmutable::parse(
            $this->starts_on->toDateString(), config('lms.schedule_timezone'),
        )->utc();
    }

    /** 23:59:59 on the end date, the last second the course runs, as a UTC instant; null without an end date. */
    public function endsAt(): ?CarbonImmutable
    {
        return $this->ends_on === null ? null : CarbonImmutable::parse(
            $this->ends_on->toDateString().' 23:59:59', config('lms.schedule_timezone'),
        )->utc();
    }

    public function hasStarted(?CarbonInterface $now = null): bool
    {
        $startsAt = $this->startsAt();

        return $startsAt === null || ($now ?? now())->greaterThanOrEqualTo($startsAt);
    }

    public function hasEnded(?CarbonInterface $now = null): bool
    {
        $endsAt = $this->endsAt();

        // Whole seconds: a moment inside the last second is still on the end date.
        return $endsAt !== null && ($now ?? now())->getTimestamp() > $endsAt->getTimestamp();
    }

    public function isRunning(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->hasStarted($now) && ! $this->hasEnded($now);
    }

    /** One of `no_dates`, `not_started`, `running` or `ended`, for the badges. */
    public function dateState(?CarbonInterface $now = null): string
    {
        if ($this->starts_on === null && $this->ends_on === null) {
            return 'no_dates';
        }
        $now ??= now();

        return match (true) {
            ! $this->hasStarted($now) => 'not_started',
            $this->hasEnded($now) => 'ended',
            default => 'running',
        };
    }

    /**
     * Why an enrolled student cannot use the lessons and quizzes now: "Lessons open on …" before the
     * start date, "This course ended on …" after the end date; null while the course runs.
     */
    public function accessClosedMessage(?CarbonInterface $now = null): ?string
    {
        $now ??= now();

        return match (true) {
            ! $this->hasStarted($now) => self::notStartedMessage($this->starts_on),
            $this->hasEnded($now) => self::endedMessage($this->ends_on),
            default => null,
        };
    }

    public static function notStartedMessage(?CarbonInterface $startsOn): string
    {
        return "Lessons open on {$startsOn?->format('d M Y')}.";
    }

    public static function endedMessage(?CarbonInterface $endsOn): string
    {
        return "This course ended on {$endsOn?->format('d M Y')}.";
    }

    /** Students may enrol before the start date, but not after the end date. */
    public function isOpenForEnrolment(): bool
    {
        return $this->isListed() && ! $this->hasEnded();
    }

    /** Whether students can see the course at all: published, in an active department. Ended courses stay listed. */
    public function isListed(): bool
    {
        return $this->status === CourseStatus::Published && $this->department->active;
    }

    /** What a student is told instead of being offered enrolment, once the course has an end date behind it. */
    public function enrolmentClosedMessage(): string
    {
        return "Enrolment for this course closed on {$this->ends_on?->format('d M Y')}.";
    }

    public function scopeCatalogue(Builder $query): Builder
    {
        return $query->where('status', CourseStatus::Published->value)
            ->whereHas('department', fn (Builder $d) => $d->where('active', true));
    }

    /** Courses a staff member manages: all for a super admin, their department's for a department admin, assigned ones for faculty. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }
        if ($user->role === Role::DeptAdmin) {
            return $query->where('department_id', $user->department_id);
        }

        if ($user->department_id === null) {
            return $query->whereRaw('1 = 0');
        }

        // Same department too, so a stale assignment does not follow a transferred faculty member.
        return $query->where('department_id', $user->department_id)
            ->whereHas('faculty', fn (Builder $q) => $q->where('users.id', $user->id));
    }
}
