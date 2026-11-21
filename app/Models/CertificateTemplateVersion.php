<?php

namespace App\Models;

use Database\Factories\CertificateTemplateVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One saved layout of a template. Versions are never changed after they are created. */
class CertificateTemplateVersion extends Model
{
    /** @use HasFactory<CertificateTemplateVersionFactory> */
    use HasFactory;

    protected $fillable = [
        'template_id',
        'version',
        'page_size',
        'orientation',
        'background_asset_id',
        'elements',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'elements' => 'array',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }

    public function background(): BelongsTo
    {
        return $this->belongsTo(TemplateAsset::class, 'background_asset_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
