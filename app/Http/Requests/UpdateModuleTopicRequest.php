<?php

namespace App\Http\Requests;

class UpdateModuleTopicRequest extends ModuleMaterialRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $partial = $this->isMethod('PATCH');
        $sometimes = $partial ? ['sometimes'] : [];

        return [
            'topic_code' => [...$sometimes, 'required', 'string', 'max:20'],
            'title' => [...$sometimes, 'required', 'string', 'max:255'],
            ...$this->materialRules(creating: false, partial: $partial),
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
            'pdf_file.file' => 'Berkas PDF yang diunggah tidak valid.',
            'pdf_file.mimes' => 'Berkas subbab harus berformat PDF (.pdf).',
            'pdf_file.mimetypes' => 'Berkas subbab harus berupa dokumen PDF yang valid.',
            'pdf_file.max' => 'Ukuran berkas PDF maksimal 20 MB.',
        ];
    }
}
