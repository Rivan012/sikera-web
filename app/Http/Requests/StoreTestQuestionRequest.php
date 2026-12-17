<?php

namespace App\Http\Requests;

use App\Models\TestQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

abstract class StoreTestQuestionRequest extends FormRequest
{
    public const QUESTION_RULES = [
        'answer_format' => ['required', 'string', 'in:'.TestQuestion::FORMAT_MULTIPLE_CHOICE.','.TestQuestion::FORMAT_LIKERT],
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
        $normalized = self::normalizePayload($this->all(), $this);

        $this->merge([
            'answer_format' => $normalized['answer_format'],
            'correct_answer' => $normalized['correct_answer'] ?? null,
            ...(array_key_exists('options', $normalized) ? ['options' => $normalized['options']] : []),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizePayload(array $input, ?Request $request = null, ?TestQuestion $existing = null): array
    {
        $rawFormat = $input['answer_format'] ?? null;
        if (is_string($rawFormat) && trim($rawFormat) !== '') {
            $format = strtolower(trim($rawFormat));
        } else {
            $format = $existing?->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE;
        }

        $hasOptionsKey = array_key_exists('options', $input);
        $rawOptions = $hasOptionsKey
            ? $input['options']
            : (($request ? self::legacyOptions($request) : null) ?? $existing?->options);

        $isLikert = $format === TestQuestion::FORMAT_LIKERT;

        if (is_array($rawOptions)) {
            $normalizedOptions = [];
            $index = 0;

            foreach ($rawOptions as $key => $item) {
                if (is_array($item)) {
                    $option = $item;

                    if (! array_key_exists('label', $option) || $option['label'] === null || $option['label'] === '') {
                        $option['label'] = chr(65 + $index);
                    } elseif (is_scalar($option['label'])) {
                        $option['label'] = strtoupper(trim((string) $option['label']));
                    }

                    if (array_key_exists('text', $option) && is_scalar($option['text'])) {
                        $option['text'] = trim((string) $option['text']);
                    }

                    if ($isLikert) {
                        if (array_key_exists('points', $option)) {
                            $rawPoints = $option['points'];
                            if (is_int($rawPoints)) {
                                $option['points'] = $rawPoints;
                            } elseif (is_string($rawPoints) && preg_match('/\A-?\d+\z/', trim($rawPoints)) === 1) {
                                $option['points'] = (int) trim($rawPoints);
                            }
                        }
                    } else {
                        unset($option['points']);
                    }

                    $normalizedOptions[] = $option;
                } elseif (is_string($key) && ! is_numeric($key) && is_scalar($item)) {
                    $option = [
                        'label' => strtoupper(trim($key)),
                        'text' => trim((string) $item),
                    ];
                    $normalizedOptions[] = $option;
                } else {
                    $normalizedOptions[] = $item;
                }

                $index++;
            }

            $input['options'] = $normalizedOptions;
        } elseif ($rawOptions !== null) {
            $input['options'] = $rawOptions;
        }

        $input['answer_format'] = $format;

        if ($isLikert) {
            $input['correct_answer'] = null;
        } elseif (isset($input['correct_answer']) && is_string($input['correct_answer'])) {
            $input['correct_answer'] = strtoupper(trim($input['correct_answer']));
        }

        return $input;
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
    public static function rulesForFormat(?string $format): array
    {
        $base = [
            'answer_format' => ['required', 'string', 'in:'.TestQuestion::FORMAT_MULTIPLE_CHOICE.','.TestQuestion::FORMAT_LIKERT],
            'question_text' => ['required', 'string', 'max:2000'],
            'options' => ['required', 'array', 'min:2', 'max:26'],
            'options.*.label' => ['required', 'string', 'regex:/\A[A-Z]\z/', 'distinct:strict'],
            'options.*.text' => ['required', 'string', 'max:1000'],
            'explanation' => ['nullable', 'string', 'max:2000'],
        ];

        if ($format === TestQuestion::FORMAT_LIKERT) {
            return [
                ...$base,
                'options.*' => ['array:label,text,points'],
                'options.*.points' => ['required', 'integer', 'min:0', 'max:5'],
                'correct_answer' => ['nullable'],
            ];
        }

        return [
            ...$base,
            'options.*' => ['array:label,text'],
            'correct_answer' => ['required', 'string', 'in_array:options.*.label'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function validateLikertPoints(Validator $validator, array $data): void
    {
        if (($data['answer_format'] ?? null) !== TestQuestion::FORMAT_LIKERT) {
            return;
        }

        foreach ($validator->errors()->keys() as $key) {
            if ($key === 'options' || str_starts_with($key, 'options.')) {
                return;
            }
        }

        $options = $data['options'] ?? [];
        if (! is_array($options) || $options === []) {
            return;
        }

        $points = array_map(
            fn (mixed $option): int => is_array($option) && isset($option['points']) && is_int($option['points']) ? $option['points'] : 0,
            $options
        );

        if (max($points) < 1) {
            $validator->errors()->add('options', 'Minimal satu pilihan pada Skala Likert harus memiliki poin lebih dari 0.');
        }
    }

    /**
     * @return array<string, string>
     */
    public static function defaultMessages(): array
    {
        return [
            'answer_format.in' => 'Pilih bentuk soal Pilihan Ganda atau Skala Likert.',
            'options.required' => 'Tambahkan minimal dua pilihan jawaban.',
            'options.min' => 'Tambahkan minimal dua pilihan jawaban.',
            'options.max' => 'Jumlah pilihan jawaban maksimal 26.',
            'options.*.text.required' => 'Isi teks pilihan jawaban ini.',
            'options.*.label.distinct' => 'Setiap pilihan harus memiliki huruf yang berbeda.',
            'options.*.points.required' => 'Tentukan bobot poin (0 sampai 5) untuk pilihan ini.',
            'options.*.points.integer' => 'Bobot poin pilihan harus berupa angka bulat 0 sampai 5.',
            'options.*.points.min' => 'Bobot poin pilihan minimal 0.',
            'options.*.points.max' => 'Bobot poin pilihan maksimal 5.',
            'correct_answer.required' => 'Pilih kunci jawaban yang benar.',
            'correct_answer.in_array' => 'Pilih kunci dari pilihan jawaban yang tersedia.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return self::rulesForFormat(is_string($this->input('answer_format')) ? $this->input('answer_format') : null);
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                self::validateLikertPoints($validator, $this->all());
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::defaultMessages();
    }
}
