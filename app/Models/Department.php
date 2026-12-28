<?php

namespace App\Models;

use App\Services\PublicCatalogue;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'logo_path',
        'active',
        'default_watch_percent',
        'default_pass_percent',
        'default_template_id',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => PublicCatalogue::forget());
        static::deleted(fn () => PublicCatalogue::forget());
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'default_watch_percent' => 'integer',
            'default_pass_percent' => 'integer',
        ];
    }

    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value) => strtoupper(trim($value)));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function defaultTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'default_template_id');
    }

    public function certificateTemplates(): HasMany
    {
        return $this->hasMany(CertificateTemplate::class);
    }

    public function gradeBands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderByDesc('min_percent');
    }

    /** The label of the highest band whose min_percent is at most $percent, or null when none matches. */
    public function gradeFor(int $percent): ?string
    {
        $bands = $this->relationLoaded('gradeBands') ? $this->gradeBands : $this->gradeBands()->get();

        return $bands->sortByDesc('min_percent')->first(fn (GradeBand $b) => $b->min_percent <= $percent)?->label;
    }

    /** Two letters that stand for the department where there is no logo: "PH", "CM" (Community Medicine). */
    public function initials(): string
    {
        $words = preg_split('/[^\pL\pN]+/u', $this->name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($words[0] ?? '', 0, 2);

        return mb_strtoupper($letters);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
