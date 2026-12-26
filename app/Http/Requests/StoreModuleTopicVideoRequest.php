<?php

namespace App\Http\Requests;

use App\Models\ModuleTopicVideo;
use Illuminate\Foundation\Http\FormRequest;

class StoreModuleTopicVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function isBatchPayload(): bool
    {
        if ($this->has('videos')) {
            return true;
        }

        return ! $this->hasAny(['position', 'youtube_video_id', 'description']);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('videos')) {
            $videos = $this->input('videos');
            if (! is_array($videos)) {
                return;
            }

            $normalized = [];
            foreach ($videos as $index => $item) {
                if (! is_array($item)) {
                    $normalized[$index] = $item;

                    continue;
                }

                $entry = $item;
                if (isset($entry['youtube_video_id']) && is_string($entry['youtube_video_id'])) {
                    $entry['youtube_video_id'] = ModuleTopicVideo::normalizeYoutubeInput($entry['youtube_video_id']);
                }

                if (array_key_exists('description', $entry) && is_string($entry['description'])) {
                    $trimmedDesc = trim($entry['description']);
                    $entry['description'] = $trimmedDesc === '' ? null : $trimmedDesc;
                }

                $normalized[$index] = $entry;
            }

            $this->merge(['videos' => $normalized]);

            return;
        }

        $merged = [];

        $video = $this->input('youtube_video_id');
        if (is_string($video)) {
            $merged['youtube_video_id'] = ModuleTopicVideo::normalizeYoutubeInput($video);
        }

        $description = $this->input('description');
        if (is_string($description)) {
            $trimmedDesc = trim($description);
            $merged['description'] = $trimmedDesc === '' ? null : $trimmedDesc;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        if ($this->isBatchPayload()) {
            return [
                'videos' => ['required', 'array', 'min:1', 'max:'.ModuleTopicVideo::MAX_PER_TOPIC],
                'videos.*' => ['required', 'array'],
                'videos.*.position' => ['required', 'string', 'in:start,middle,end'],
                'videos.*.youtube_video_id' => ['required', 'string', 'regex:'.ModuleTopicVideo::YOUTUBE_ID_PATTERN],
                'videos.*.description' => ['nullable', 'string', 'max:5000'],
            ];
        }

        return [
            'position' => ['required', 'string', 'in:start,middle,end'],
            'youtube_video_id' => ['required', 'string', 'regex:'.ModuleTopicVideo::YOUTUBE_ID_PATTERN],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'videos.required' => 'Tambahkan minimal satu video materi.',
            'videos.array' => 'Format daftar video tidak valid.',
            'videos.min' => 'Tambahkan minimal satu video materi.',
            'videos.max' => 'Jumlah video maksimal '.ModuleTopicVideo::MAX_PER_TOPIC.' per subbab materi.',
            'videos.*.position.required' => 'Pilih posisi video awal, tengah, atau akhir.',
            'videos.*.position.in' => 'Pilih posisi video awal, tengah, atau akhir.',
            'videos.*.youtube_video_id.required' => 'Tautan video YouTube wajib diisi.',
            'videos.*.youtube_video_id.string' => 'Masukkan tautan video YouTube yang valid.',
            'videos.*.youtube_video_id.regex' => 'Masukkan tautan video YouTube yang valid.',
            'videos.*.description.string' => 'Deskripsi video harus berupa teks yang valid.',
            'videos.*.description.max' => 'Deskripsi video maksimal 5.000 karakter.',
            'position.required' => 'Pilih posisi video awal, tengah, atau akhir.',
            'position.in' => 'Pilih posisi video awal, tengah, atau akhir.',
            'youtube_video_id.required' => 'Tautan video YouTube wajib diisi.',
            'youtube_video_id.string' => 'Masukkan tautan video YouTube yang valid.',
            'youtube_video_id.regex' => 'Masukkan tautan video YouTube yang valid.',
            'description.string' => 'Deskripsi video harus berupa teks yang valid.',
            'description.max' => 'Deskripsi video maksimal 5.000 karakter.',
        ];
    }

    /**
     * @return list<array{position: string, youtube_video_id: string, description: string|null}>
     */
    public function normalizedVideos(): array
    {
        $validated = $this->validated();

        if ($this->isBatchPayload()) {
            return array_values(array_map(
                static fn (array $item): array => [
                    'position' => $item['position'],
                    'youtube_video_id' => $item['youtube_video_id'],
                    'description' => $item['description'] ?? null,
                ],
                $validated['videos'],
            ));
        }

        return [[
            'position' => $validated['position'],
            'youtube_video_id' => $validated['youtube_video_id'],
            'description' => $validated['description'] ?? null,
        ]];
    }
}
