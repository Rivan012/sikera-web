<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModuleTopicQuiz extends Model
{
    protected $fillable = [
        'module_topic_id',
        'position',
    ];

    /**
     * @return BelongsTo<ModuleTopic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(ModuleTopic::class, 'module_topic_id');
    }

    /**
     * @return HasMany<ModuleTopicQuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(ModuleTopicQuizQuestion::class)->orderBy('order_index');
    }

    /**
     * @return HasMany<ModuleTopicQuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(ModuleTopicQuizAttempt::class);
    }
}
