<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreModuleTopicQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'position' => ['required', 'string', 'in:start,middle,end'],
            'questions' => ['required', 'array', 'min:1', 'max:10'],
            'questions.*' => ['required', 'array:question_text,options,correct_answer,explanation'],
            'questions.*.question_text' => ['required', 'string', 'max:2000'],
            'questions.*.options' => ['required', 'array', 'min:2', 'max:6'],
            'questions.*.options.*' => ['required', 'array:label,text'],
            'questions.*.options.*.label' => ['required', 'string', 'regex:/\A[A-F]\z/'],
            'questions.*.options.*.text' => ['required', 'string', 'max:1000'],
            'questions.*.correct_answer' => ['required', 'string', 'regex:/\A[A-F]\z/'],
            'questions.*.explanation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'position.in' => 'Pilih posisi kuis awal, tengah, atau akhir.',
            'questions.required' => 'Tambahkan minimal satu soal kuis.',
            'questions.min' => 'Tambahkan minimal satu soal kuis.',
            'questions.max' => 'Jumlah soal kuis maksimal 10.',
            'questions.*.options.min' => 'Setiap soal harus memiliki minimal dua pilihan.',
            'questions.*.options.max' => 'Setiap soal maksimal memiliki enam pilihan.',
            'questions.*.correct_answer.regex' => 'Kunci jawaban harus sesuai label pilihan A sampai F.',
        ];
    }
}
