<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleTopicQuizQuestion extends Model
{
    protected $hidden = [
        'correct_answer',
    ];

    protected $fillable = [
        'module_topic_quiz_id',
        'question_text',
        'options',
        'correct_answer',
        'explanation',
        'order_index',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'order_index' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ModuleTopicQuiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(ModuleTopicQuiz::class, 'module_topic_quiz_id');
    }
}
