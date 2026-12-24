<?php

namespace App\Services;

use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use Illuminate\Validation\ValidationException;

class ModuleTopicVideoService
{
    /**
     * @param  array{position: string, youtube_video_id: string, description?: string|null}  $validated
     */
    public function saveVideo(ModuleTopic $topic, array $validated): ModuleTopicVideo
    {
        if (! $topic->hasPdf()) {
            throw ValidationException::withMessages([
                'topic_id' => 'Video hanya dapat ditambahkan ke materi PDF.',
            ]);
        }

        return $topic->video()->updateOrCreate(
            ['module_topic_id' => $topic->id],
            [
                'youtube_video_id' => $validated['youtube_video_id'],
                'position' => $validated['position'],
                'description' => $validated['description'] ?? null,
            ],
        );
    }
}
