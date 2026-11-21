<?php

namespace App\Models;

use Database\Factories\GradeBandFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeBand extends Model
{
    /** @use HasFactory<GradeBandFactory> */
    use HasFactory;

    protected $fillable = [
        'department_id',
        'min_percent',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'min_percent' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
