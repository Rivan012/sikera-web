<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreModuleTopicVideoRequest extends FormRequest
{
    private const YOUTUBE_ID_PATTERN = '/\A[A-Za-z0-9_-]{11}\z/';

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        $video = $this->input('youtube_video_id');
        if (is_string($video)) {
            $trimmed = trim($video);
            $id = $this->youtubeIdFromUrl($trimmed);
            if ($id !== null && preg_match(self::YOUTUBE_ID_PATTERN, $id) === 1) {
                $trimmed = $id;
            }

            $merged['youtube_video_id'] = $trimmed === '' ? null : $trimmed;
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

    private function youtubeIdFromUrl(string $input): ?string
    {
        $url = parse_url($input);
        if (! in_array(strtolower($url['scheme'] ?? ''), ['https', 'http'], true)) {
            return null;
        }

        $host = strtolower($url['host'] ?? '');
        $path = $url['path'] ?? '';

        if ($host === 'youtu.be') {
            return trim($path, '/');
        }

        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            return null;
        }

        if ($path === '/watch') {
            parse_str($url['query'] ?? '', $query);

            return is_string($query['v'] ?? null) ? $query['v'] : null;
        }

        return preg_match('~\A/(?:embed|shorts|live)/([^/]+)/?\z~', $path, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'position' => ['required', 'string', 'in:start,middle,end'],
            'youtube_video_id' => ['required', 'string', 'regex:'.self::YOUTUBE_ID_PATTERN],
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
