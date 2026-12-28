<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What the public home page may show: published courses of active departments, and nothing
 * about students. Counts and lists without a search are cached for a minute.
 */
class PublicCatalogue
{
    /** A course counts as new for this long after it was first published. */
    public const NEW_DAYS = 30;

    private const CACHE_SECONDS = 60;

    private const JUST_ADDED = 6;

    /** Drops the cached counts and lists; called whenever a course or department changes. */
    public static function forget(): void
    {
        foreach (['home.stats', 'home.departments', 'home.just-added.'.self::JUST_ADDED] as $key) {
            Cache::forget($key);
        }
    }

    /** @return array{courses:int, departments:int, certificates:int, new_this_month:int} */
    public function stats(): array
    {
        return Cache::remember('home.stats', self::CACHE_SECONDS, fn () => [
            'courses' => Course::catalogue()->count(),
            'departments' => Department::active()->count(),
            'certificates' => Certificate::active()->count(),
            'new_this_month' => $this->onlyNew(Course::catalogue())->count(),
        ]);
    }

    /** Courses published in the last 30 days, newest first. */
    public function justAdded(int $limit = self::JUST_ADDED): Collection
    {
        return Cache::remember("home.just-added.{$limit}", self::CACHE_SECONDS, fn () => $this->onlyNew($this->cards())
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit($limit)->get());
    }

    /** Active departments with at least one published course, with their course counts. */
    public function departments(): Collection
    {
        return Cache::remember('home.departments', self::CACHE_SECONDS, fn () => Department::active()
            ->whereHas('courses', fn (Builder $q) => $this->onlyPublished($q))
            ->withCount([
                'courses as published_courses_count' => fn (Builder $q) => $this->onlyPublished($q),
                'courses as new_courses_count' => fn (Builder $q) => $this->onlyNew($this->onlyPublished($q)),
            ])
            ->orderBy('name')->get());
    }

    /** Every published course by title, optionally narrowed by a search and a department code. */
    public function courses(?string $q, ?string $departmentCode, int $perPage = 12): LengthAwarePaginator
    {
        $q = mb_substr(trim((string) $q), 0, 100);
        // % and _ are what the visitor typed, not wildcards.
        $like = '%'.addcslashes($q, '%_\\').'%';

        return $this->cards()
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->where('title', 'like', $like)->orWhere('description', 'like', $like)))
            ->when((string) $departmentCode !== '', fn (Builder $query) => $query
                ->whereHas('department', fn (Builder $d) => $d->where('code', $departmentCode)))
            ->orderBy('title')->orderBy('id')
            ->paginate($perPage);
    }

    /** Published courses with everything a public card shows. Only teachers' names are loaded from users. */
    private function cards(): Builder
    {
        return Course::catalogue()
            ->with(['department', 'faculty' => self::teachers()])
            ->withCount('lessons')
            ->withSum('lessons as video_seconds', 'video_duration_seconds');
    }

    /** Eager-load constraint for the teachers a public page names: active staff, and nothing but their names. */
    public static function teachers(): Closure
    {
        return fn ($q) => $q->select(['users.id', 'users.name', 'users.department_id'])
            ->where('users.status', UserStatus::Active->value)
            ->where('users.role', '!=', Role::Student->value)
            ->orderBy('users.name');
    }

    private function onlyPublished(Builder $query): Builder
    {
        return $query->where('status', CourseStatus::Published->value);
    }

    private function onlyNew(Builder $query): Builder
    {
        return $query->where('published_at', '>=', now()->subDays(self::NEW_DAYS));
    }
}
