<?php

namespace App\Http\Requests;

class StorePretestQuestionRequest extends StoreTestQuestionRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'module_target' => ['required', 'integer', 'exists:educational_modules,module_number'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'module_target.required' => 'Pilih modul untuk soal Pre-Test ini.',
            'module_target.exists' => 'Modul yang dipilih tidak ditemukan.',
            'question_text.required' => 'Teks pertanyaan Pre-Test wajib diisi.',
        ];
    }
}
