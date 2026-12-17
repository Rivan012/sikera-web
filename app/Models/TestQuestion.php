<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TestQuestion extends Model
{
    public const TYPE_PRETEST = 'pre_test';

    public const TYPE_POSTTEST = 'post_test';

    public const FORMAT_MULTIPLE_CHOICE = 'multiple_choice';

    public const FORMAT_LIKERT = 'likert';

    protected $attributes = [
        'answer_format' => self::FORMAT_MULTIPLE_CHOICE,
    ];

    protected $fillable = [
        'question_type',
        'answer_format',
        'module_target',
        'question_text',
        'options',
        'correct_answer',
        'explanation',
    ];

    protected $casts = [
        'module_target' => 'integer',
        'options' => 'array',
    ];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePreTest(Builder $query): Builder
    {
        return $query->where('question_type', self::TYPE_PRETEST);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePostTest(Builder $query): Builder
    {
        return $query->where('question_type', self::TYPE_POSTTEST);
    }

    public function isLikert(): bool
    {
        return ($this->answer_format ?? self::FORMAT_MULTIPLE_CHOICE) === self::FORMAT_LIKERT;
    }

    /**
     * @return array<int, array{label: string, text: string, points?: int}>
     */
    public function getOptionsAttribute(mixed $value): array
    {
        $raw = is_string($value) ? json_decode($value, true) : $value;
        $format = $this->attributes['answer_format'] ?? self::FORMAT_MULTIPLE_CHOICE;

        return static::normalizeOptions($raw, is_string($format) ? $format : self::FORMAT_MULTIPLE_CHOICE);
    }

    /**
     * @return array<int, array{label: string, text: string, points?: int}>
     */
    public function getFormattedOptionsAttribute(): array
    {
        return $this->options;
    }

    /**
     * Opsi soal untuk responden tanpa mengekspos bobot poin Skala Likert.
     *
     * @return list<array{label: string, text: string}>
     */
    public function publicOptions(): array
    {
        return array_values(array_map(
            fn (array $option): array => [
                'label' => $option['label'],
                'text' => $option['text'],
            ],
            $this->options
        ));
    }

    public function maxPoints(): int
    {
        if (! $this->isLikert()) {
            return 1;
        }

        $points = array_map(
            fn (array $option): int => (int) ($option['points'] ?? 0),
            $this->options
        );

        return $points !== [] ? max($points) : 0;
    }

    /**
     * @return array{earned_points: int, max_points: int, ratio: float, is_full_score: bool}
     */
    public function scoreAnswer(?string $answer): array
    {
        $normalized = strtoupper(trim((string) $answer));

        if ($this->isLikert()) {
            $maxPoints = $this->maxPoints();
            $matched = null;

            if ($normalized !== '') {
                foreach ($this->options as $option) {
                    if (strtoupper($option['label']) === $normalized) {
                        $matched = $option;
                        break;
                    }
                }
            }

            $earnedPoints = $matched !== null ? (int) ($matched['points'] ?? 0) : 0;
            $ratio = $maxPoints > 0 ? ($earnedPoints / $maxPoints) : 0.0;

            return [
                'earned_points' => $earnedPoints,
                'max_points' => $maxPoints,
                'ratio' => $ratio,
                'is_full_score' => $maxPoints > 0 && $earnedPoints === $maxPoints,
            ];
        }

        $correct = strtoupper(trim((string) ($this->correct_answer ?? '')));
        $isCorrect = $normalized !== '' && $correct !== '' && $normalized === $correct;

        return [
            'earned_points' => $isCorrect ? 1 : 0,
            'max_points' => 1,
            'ratio' => $isCorrect ? 1.0 : 0.0,
            'is_full_score' => $isCorrect,
        ];
    }

    public function scoreAnswerRatio(?string $answer): float
    {
        return $this->scoreAnswer($answer)['ratio'];
    }

    public function isFullScoreAnswer(?string $answer): bool
    {
        return $this->scoreAnswer($answer)['is_full_score'];
    }

    /**
     * @return array<int, array{label: string, text: string, points?: int}>
     */
    public static function normalizeOptions(mixed $rawOptions, ?string $answerFormat = null): array
    {
        if (empty($rawOptions)) {
            return [];
        }

        if (is_string($rawOptions)) {
            $decoded = json_decode($rawOptions, true);
            $rawOptions = is_array($decoded) ? $decoded : [$rawOptions];
        }

        if (! is_array($rawOptions)) {
            return [];
        }

        $isLikert = $answerFormat === self::FORMAT_LIKERT;
        $normalized = [];
        $index = 0;

        foreach ($rawOptions as $key => $val) {
            if (is_array($val) && (isset($val['label']) || isset($val['text']))) {
                $rawLabel = $val['label'] ?? chr(65 + $index);
                $rawText = $val['text'] ?? '';
                $label = is_scalar($rawLabel) ? strtoupper(trim((string) $rawLabel)) : '';
                $text = is_scalar($rawText) ? trim((string) $rawText) : '';
            } elseif (is_string($key) && ! is_numeric($key)) {
                $label = strtoupper(trim($key));
                $text = is_string($val) ? trim($val) : (string) json_encode($val);
            } else {
                $label = chr(65 + $index);
                $text = is_string($val) ? trim($val) : (string) json_encode($val);
            }

            $item = [
                'label' => $label,
                'text' => $text,
            ];

            $hasNumericPoints = is_array($val) && array_key_exists('points', $val) && is_numeric($val['points']);
            if ($isLikert || ($answerFormat === null && $hasNumericPoints)) {
                $rawPoints = $hasNumericPoints ? (int) $val['points'] : 0;
                $item['points'] = max(0, min(5, $rawPoints));
            }

            $normalized[] = $item;
            $index++;
        }

        return $normalized;
    }
}
