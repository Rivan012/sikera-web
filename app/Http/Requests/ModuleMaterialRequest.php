<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class ModuleMaterialRequest extends FormRequest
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
            $input = trim($video);
            $id = $this->youtubeIdFromUrl($input);
            if ($id !== null && preg_match(self::YOUTUBE_ID_PATTERN, $id)) {
                $input = $id;
            }

            $merged['youtube_video_id'] = $input === '' ? null : $input;
        }

        $description = $this->input('material_description');
        if (is_string($description)) {
            $trimmed = trim($description);
            $merged['material_description'] = $trimmed === '' ? null : $trimmed;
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

        return preg_match('~\A/(?:embed|shorts|live)/([^/]+)/?\z~', $path, $matches) ? $matches[1] : null;
    }

    /**
     * @return array<string, list<string>>
     */
    protected function materialRules(bool $creating, bool $partial = false): array
    {
        $requireVideoWhenTypeIsVideo = ! $partial || $this->exists('youtube_video_id');

        return [
            'material_type' => ['nullable', 'in:pdf,video'],
            'youtube_video_id' => [
                'nullable',
                ...($requireVideoWhenTypeIsVideo ? ['required_if:material_type,video'] : []),
                'prohibited_if:material_type,pdf',
                'string',
                'regex:'.self::YOUTUBE_ID_PATTERN,
            ],
            'material_description' => ['nullable', 'string', 'max:5000'],
            'pdf_file' => [
                'nullable',
                ...($creating ? ['required_if:material_type,pdf', 'required_without_all:material_type,youtube_video_id'] : []),
                'prohibited_if:material_type,video',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf',
                'max:20480',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'material_type.in' => 'Pilih jenis materi PDF atau Video YouTube.',
            'pdf_file.prohibited_if' => 'Pilih satu jenis materi, PDF atau Video YouTube.',
            'youtube_video_id.prohibited_if' => 'Pilih satu jenis materi, PDF atau Video YouTube.',
            'youtube_video_id.required_if' => 'Tautan video YouTube wajib diisi.',
            'youtube_video_id.string' => 'Masukkan tautan video YouTube yang valid.',
            'youtube_video_id.regex' => 'Masukkan tautan video YouTube yang valid.',
            'material_description.string' => 'Deskripsi materi harus berupa teks yang valid.',
            'material_description.max' => 'Deskripsi materi maksimal 5.000 karakter.',
        ];
    }
}
