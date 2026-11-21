<?php

namespace App\Models;

use Database\Factories\TemplateAssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * An uploaded certificate image (PNG on the private disk). Immutable: replacing an
 * asset means uploading a new one, so issued certificates and old versions never change.
 */
class TemplateAsset extends Model
{
    /** @use HasFactory<TemplateAssetFactory> */
    use HasFactory;

    public const TYPES = ['background', 'logo', 'signature', 'image'];

    protected $fillable = [
        'department_id',
        'type',
        'path',
        'original_name',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Template assets are immutable.'));
        static::deleting(fn () => throw new LogicException('Template assets are never deleted.'));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
