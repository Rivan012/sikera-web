<?php

namespace App\Http\Requests;

use App\Models\ModuleTopicVideo;
use Illuminate\Foundation\Http\FormRequest;

class AddModuleTopicVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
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
            'position.required' => 'Pilih posisi video awal, tengah, atau akhir.',
            'position.in' => 'Pilih posisi video awal, tengah, atau akhir.',
            'youtube_video_id.required' => 'Tautan video YouTube wajib diisi.',
            'youtube_video_id.string' => 'Masukkan tautan video YouTube yang valid.',
            'youtube_video_id.regex' => 'Masukkan tautan video YouTube yang valid.',
            'description.string' => 'Deskripsi video harus berupa teks yang valid.',
            'description.max' => 'Deskripsi video maksimal 5.000 karakter.',
        ];
    }
}
