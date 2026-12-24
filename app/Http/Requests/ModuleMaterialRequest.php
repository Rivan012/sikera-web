<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class ModuleMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    protected function materialRules(bool $creating): array
    {
        return [
            'pdf_file' => [
                $creating ? 'required' : 'nullable',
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
            'pdf_file.file' => 'Berkas PDF materi tidak valid.',
            'pdf_file.mimes' => 'Berkas materi subbab harus berformat PDF (.pdf).',
            'pdf_file.mimetypes' => 'Berkas materi subbab harus berupa dokumen PDF yang valid.',
            'pdf_file.max' => 'Ukuran berkas PDF maksimal 20 MB.',
        ];
    }
}
