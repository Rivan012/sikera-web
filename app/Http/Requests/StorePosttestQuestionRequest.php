<?php

namespace App\Http\Requests;

class StorePosttestQuestionRequest extends StoreTestQuestionRequest
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'question_text.required' => 'Teks pertanyaan Post-Test wajib diisi.',
        ];
    }
}
