<?php

namespace App\Http\Requests;

class StorePretestQuestionRequest extends StoreTestQuestionRequest
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'question_text.required' => 'Teks pertanyaan Pre-Test wajib diisi.',
        ];
    }
}
