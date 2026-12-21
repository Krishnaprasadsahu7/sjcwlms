<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One published appearance snapshot. Rows are immutable; the highest id is live. */
class AppearanceVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['data', 'published_by'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
