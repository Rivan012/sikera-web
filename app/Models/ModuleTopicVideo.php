<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleTopicVideo extends Model
{
    protected $fillable = [
        'module_topic_id',
        'youtube_video_id',
        'position',
        'description',
    ];

    /**
     * @return BelongsTo<ModuleTopic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(ModuleTopic::class, 'module_topic_id');
    }

    public function embedUrl(): string
    {
        return "https://www.youtube.com/embed/{$this->youtube_video_id}";
    }
}
