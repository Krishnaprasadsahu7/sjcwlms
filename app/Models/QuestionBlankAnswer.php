<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionBlankAnswer extends Model
{
    public $timestamps = false;

    protected $fillable = ['question_id', 'blank_index', 'answer_text'];

    protected function casts(): array
    {
        return ['blank_index' => 'integer'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
