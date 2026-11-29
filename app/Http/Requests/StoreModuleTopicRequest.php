<?php

namespace App\Http\Requests;

class StoreModuleTopicRequest extends ModuleMaterialRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'topic_code' => ['required', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:255'],
            ...$this->materialRules(creating: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'topic_code.required' => 'Kode subbab wajib diisi.',
            'title.required' => 'Judul subbab wajib diisi.',
            'pdf_file.required_if' => 'Berkas PDF subbab wajib diunggah.',
            'pdf_file.required_without_all' => 'Berkas PDF subbab wajib diunggah.',
            'pdf_file.file' => 'Berkas PDF yang diunggah tidak valid.',
            'pdf_file.mimes' => 'Berkas subbab harus berformat PDF (.pdf).',
            'pdf_file.mimetypes' => 'Berkas subbab harus berupa dokumen PDF yang valid.',
            'pdf_file.max' => 'Ukuran berkas PDF maksimal 20 MB.',
        ];
    }
}
