<?php

namespace App\Models;

use Database\Factories\CertificateTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CertificateTemplate extends Model
{
    /** @use HasFactory<CertificateTemplateFactory> */
    use HasFactory;

    protected $fillable = [
        'department_id',
        'name',
        'is_archived',
    ];

    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CertificateTemplateVersion::class, 'template_id')->orderBy('version');
    }

    /** Courses that chose this template (instead of the department default). */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'template_id');
    }

    /** The version used for new certificates. */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(CertificateTemplateVersion::class, 'template_id')->ofMany('version', 'max');
    }
}
