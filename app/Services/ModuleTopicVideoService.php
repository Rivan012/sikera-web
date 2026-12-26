<?php

namespace App\Services;

use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleTopicVideoService
{
    /**
     * @param  list<array{position: string, youtube_video_id: string, description?: string|null}>  $videos
     * @return EloquentCollection<int, ModuleTopicVideo>
     */
    public function saveVideos(ModuleTopic $topic, array $videos): EloquentCollection
    {
        if (! $topic->hasPdf()) {
            throw ValidationException::withMessages([
                'topic_id' => 'Video hanya dapat ditambahkan ke materi PDF.',
            ]);
        }

        if ($videos === []) {
            throw ValidationException::withMessages([
                'videos' => 'Tambahkan minimal satu video materi.',
            ]);
        }

        if (count($videos) > ModuleTopicVideo::MAX_PER_TOPIC) {
            throw ValidationException::withMessages([
                'videos' => 'Jumlah video maksimal '.ModuleTopicVideo::MAX_PER_TOPIC.' per subbab materi.',
            ]);
        }

        return DB::transaction(function () use ($topic, $videos): EloquentCollection {
            $topic->videos()->delete();

            /** @var EloquentCollection<int, ModuleTopicVideo> $saved */
            $saved = new EloquentCollection;

            foreach (array_values($videos) as $index => $video) {
                $saved->push($topic->videos()->create([
                    'youtube_video_id' => $video['youtube_video_id'],
                    'position' => $video['position'],
                    'description' => $video['description'] ?? null,
                    'order_index' => $index + 1,
                ]));
            }

            return $saved;
        });
    }

    /**
     * @param  array{position: string, youtube_video_id: string, description?: string|null}  $validated
     */
    public function saveVideo(ModuleTopic $topic, array $validated): ModuleTopicVideo
    {
        return $this->saveVideos($topic, [$validated])->firstOrFail();
    }

    /**
     * @param  array{position: string, youtube_video_id: string, description?: string|null}  $validated
     */
    public function addVideo(ModuleTopic $topic, array $validated): ModuleTopicVideo
    {
        if (! $topic->hasPdf()) {
            throw ValidationException::withMessages([
                'topic_id' => 'Video hanya dapat ditambahkan ke materi PDF.',
            ]);
        }

        return DB::transaction(function () use ($topic, $validated): ModuleTopicVideo {
            $lockedTopic = ModuleTopic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
            $currentCount = $lockedTopic->videos()->count();

            if ($currentCount >= ModuleTopicVideo::MAX_PER_TOPIC) {
                throw ValidationException::withMessages([
                    'videos' => 'Jumlah video maksimal '.ModuleTopicVideo::MAX_PER_TOPIC.' per subbab materi.',
                ]);
            }

            $nextOrder = ((int) $lockedTopic->videos()->max('order_index')) + 1;

            return $lockedTopic->videos()->create([
                'youtube_video_id' => $validated['youtube_video_id'],
                'position' => $validated['position'],
                'description' => $validated['description'] ?? null,
                'order_index' => $nextOrder,
            ]);
        });
    }

    public function deleteVideo(ModuleTopic $topic, int $videoId): void
    {
        DB::transaction(function () use ($topic, $videoId): void {
            $video = $topic->videos()->whereKey($videoId)->firstOrFail();
            $video->delete();

            $remaining = $topic->videos()->get();
            foreach ($remaining as $index => $item) {
                $expectedOrder = $index + 1;
                if ($item->order_index !== $expectedOrder) {
                    $item->update(['order_index' => $expectedOrder]);
                }
            }
        });
    }
}
