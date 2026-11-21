<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The last certificate number used by a department in a year (incremented under a row lock). */
class CertificateSequence extends Model
{
    protected $fillable = [
        'department_id',
        'year',
        'last_value',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_value' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
