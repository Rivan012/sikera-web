<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreModuleTopicQuizAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array', 'min:1'],
            'answers.*' => ['required', 'string', 'regex:/\A[A-F]\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.required' => 'Jawaban kuis wajib dikirim.',
            'answers.array' => 'Format jawaban kuis tidak valid.',
            'answers.*.regex' => 'Jawaban harus berupa salah satu label pilihan A sampai F.',
        ];
    }
}
