<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleTopicQuizAttempt extends Model
{
    protected $fillable = [
        'module_topic_quiz_id',
        'user_id',
        'answers',
        'correct_answers',
        'total_questions',
        'score',
        'submitted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'correct_answers' => 'integer',
            'total_questions' => 'integer',
            'score' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ModuleTopicQuiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(ModuleTopicQuiz::class, 'module_topic_quiz_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
