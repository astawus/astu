<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizQuestion extends Model
{
    protected $fillable = [
        'quiz_id', 'question_type', 'question_text', 'options', 'correct_answer', 'marks', 'position',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_answer' => 'array',
            'marks' => 'decimal:2',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function isAutoGraded(): bool
    {
        return in_array($this->question_type, ['mcq', 'multiple_response', 'true_false', 'fill_blank', 'short_answer'], true);
    }
}
