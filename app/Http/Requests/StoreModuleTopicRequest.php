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
            'pdf_file.required' => 'Berkas PDF subbab wajib diunggah.',
        ];
    }
}
