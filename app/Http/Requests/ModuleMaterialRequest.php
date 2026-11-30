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
        $video = $this->input('youtube_video_id');

        if (! is_string($video)) {
            return;
        }

        $input = trim($video);
        $id = $this->youtubeIdFromUrl($input);
        if ($id !== null && preg_match(self::YOUTUBE_ID_PATTERN, $id)) {
            $input = $id;
        }

        $this->merge(['youtube_video_id' => $input === '' ? null : $input]);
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
    protected function materialRules(bool $creating): array
    {
        return [
            'material_type' => ['nullable', 'in:pptx,pdf,video'],
            'youtube_video_id' => ['nullable', 'required_if:material_type,video', 'prohibited_if:material_type,pdf,pptx', 'string', 'regex:'.self::YOUTUBE_ID_PATTERN],
            'pdf_file' => [
                'nullable',
                ...($creating ? ['required_if:material_type,pdf', 'required_without_all:material_type,youtube_video_id,pptx_file'] : []),
                'prohibited_if:material_type,video,pptx',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf',
                'max:20480',
            ],
            'pptx_file' => [
                'bail',
                'nullable',
                ...($creating ? ['required_if:material_type,pptx'] : []),
                'prohibited_if:material_type,video,pdf',
                'prohibits:pdf_file,youtube_video_id',
                'file',
                'extensions:pptx',
                'mimes:pptx',
                'max:102400',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'material_type.in' => 'Pilih jenis materi PowerPoint atau Video YouTube.',
            'pptx_file.required_if' => 'Unggah berkas PowerPoint (.pptx).',
            'pptx_file.prohibited_if' => 'Pilih satu jenis materi untuk subbab ini.',
            'pptx_file.prohibits' => 'Unggah satu berkas materi untuk subbab ini.',
            'pptx_file.file' => 'Berkas PowerPoint yang diunggah tidak valid.',
            'pptx_file.extensions' => 'Berkas materi harus berekstensi .pptx.',
            'pptx_file.mimes' => 'Berkas materi harus berupa presentasi PowerPoint (.pptx) yang valid.',
            'pptx_file.max' => 'Ukuran berkas PowerPoint maksimal 100 MB.',
            'pdf_file.prohibited_if' => 'Pilih satu jenis materi, PDF atau Video YouTube.',
            'youtube_video_id.prohibited_if' => 'Pilih satu jenis materi untuk subbab ini.',
            'youtube_video_id.required_if' => 'Tautan video YouTube wajib diisi.',
            'youtube_video_id.string' => 'Masukkan tautan video YouTube yang valid.',
            'youtube_video_id.regex' => 'Masukkan tautan video YouTube yang valid.',
        ];
    }
}
