<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

abstract class StoreTestQuestionRequest extends FormRequest
{
    public const QUESTION_RULES = [
        'question_text' => ['required', 'string', 'max:2000'],
        'options' => ['required', 'array', 'min:2', 'max:26'],
        'options.*' => ['array:label,text'],
        'options.*.label' => ['required', 'string', 'regex:/\A[A-Z]\z/', 'distinct:strict'],
        'options.*.text' => ['required', 'string', 'max:1000'],
        'correct_answer' => ['required', 'string', 'in_array:options.*.label'],
        'explanation' => ['nullable', 'string', 'max:2000'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('options') && ($options = self::legacyOptions($this)) !== null) {
            $this->merge(['options' => $options]);
        }

        if (is_string($this->input('correct_answer'))) {
            $this->merge(['correct_answer' => strtoupper(trim($this->input('correct_answer')))]);
        }
    }

    /**
     * @return list<array{label: string, text: mixed}>|null
     */
    public static function legacyOptions(Request $request): ?array
    {
        if (! $request->hasAny(['option_a', 'option_b', 'option_c', 'option_d'])) {
            return null;
        }

        return array_map(function (string $label) use ($request): array {
            $text = $request->input('option_'.strtolower($label));

            return ['label' => $label, 'text' => is_scalar($text) ? trim((string) $text) : $text];
        }, range('A', 'D'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return self::QUESTION_RULES;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'options.required' => 'Tambahkan minimal dua pilihan jawaban.',
            'options.min' => 'Tambahkan minimal dua pilihan jawaban.',
            'options.max' => 'Jumlah pilihan jawaban maksimal 26.',
            'options.*.text.required' => 'Isi teks pilihan jawaban ini.',
            'options.*.label.distinct' => 'Setiap pilihan harus memiliki huruf yang berbeda.',
            'correct_answer.required' => 'Pilih kunci jawaban yang benar.',
            'correct_answer.in_array' => 'Pilih kunci dari pilihan jawaban yang tersedia.',
        ];
    }
}
