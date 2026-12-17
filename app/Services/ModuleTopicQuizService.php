<?php

namespace App\Services;

use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Models\ModuleTopicQuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleTopicQuizService
{
    /**
     * @param array{
     *     position: string,
     *     questions: list<array{
     *         question_text: string,
     *         options: list<array{label: string, text: string}>,
     *         correct_answer: string,
     *         explanation?: string|null
     *     }>
     * } $validated
     */
    public function saveQuiz(ModuleTopic $topic, array $validated): ModuleTopicQuiz
    {
        if (! $topic->hasPdf()) {
            throw ValidationException::withMessages([
                'topic_id' => 'Kuis hanya dapat ditambahkan ke materi PDF.',
            ]);
        }

        foreach ($validated['questions'] as $index => $question) {
            $labels = array_column($question['options'], 'label');
            if (count($labels) !== count(array_unique($labels))) {
                throw ValidationException::withMessages([
                    "questions.{$index}.options" => 'Label pilihan jawaban dalam satu soal harus berbeda.',
                ]);
            }

            if (! in_array($question['correct_answer'], $labels, true)) {
                throw ValidationException::withMessages([
                    "questions.{$index}.correct_answer" => 'Kunci jawaban harus sesuai salah satu pilihan soal.',
                ]);
            }
        }

        return DB::transaction(function () use ($topic, $validated): ModuleTopicQuiz {
            $quiz = $topic->quiz()->updateOrCreate(
                ['module_topic_id' => $topic->id],
                ['position' => $validated['position']],
            );

            $quiz->questions()->delete();

            foreach ($validated['questions'] as $index => $question) {
                $quiz->questions()->create([
                    'question_text' => $question['question_text'],
                    'options' => $question['options'],
                    'correct_answer' => $question['correct_answer'],
                    'explanation' => $question['explanation'] ?? null,
                    'order_index' => $index + 1,
                ]);
            }

            return $quiz->load('questions');
        });
    }

    /**
     * @param  array<string|int, string>  $answers
     * @return array{
     *     attempt: ModuleTopicQuizAttempt,
     *     results: list<array{
     *         question_id: int,
     *         selected_answer: string,
     *         correct_answer: string,
     *         is_correct: bool,
     *         explanation: string|null
     *     }>
     * }
     */
    public function submitAttempt(ModuleTopicQuiz $quiz, User $user, array $answers): array
    {
        $quiz->loadMissing('questions');

        $questionIds = $quiz->questions->modelKeys();
        $answerIds = array_keys($answers);
        sort($questionIds, SORT_NUMERIC);
        sort($answerIds, SORT_NUMERIC);

        if ($answerIds !== $questionIds) {
            throw ValidationException::withMessages([
                'answers' => 'Jawaban harus dikirim untuk setiap soal kuis yang tersedia.',
            ]);
        }

        $correctAnswers = 0;
        $results = [];

        foreach ($quiz->questions as $question) {
            $selectedAnswer = $answers[$question->id] ?? $answers[(string) $question->id] ?? null;
            $labels = array_column($question->options, 'label');

            if (! is_string($selectedAnswer) || ! in_array($selectedAnswer, $labels, true)) {
                throw ValidationException::withMessages([
                    'answers.'.$question->id => 'Pilih jawaban yang tersedia untuk soal ini.',
                ]);
            }

            $isCorrect = $selectedAnswer === $question->correct_answer;
            if ($isCorrect) {
                $correctAnswers++;
            }

            $results[] = [
                'question_id' => $question->id,
                'selected_answer' => $selectedAnswer,
                'correct_answer' => $question->correct_answer,
                'is_correct' => $isCorrect,
                'explanation' => $question->explanation,
            ];
        }

        $totalQuestions = $quiz->questions->count();
        $score = $totalQuestions > 0
            ? (int) round(($correctAnswers / $totalQuestions) * 100)
            : 0;
        $attempt = ModuleTopicQuizAttempt::create([
            'module_topic_quiz_id' => $quiz->id,
            'user_id' => $user->id,
            'answers' => $answers,
            'correct_answers' => $correctAnswers,
            'total_questions' => $totalQuestions,
            'score' => $score,
            'submitted_at' => now(),
        ]);

        return [
            'attempt' => $attempt,
            'results' => $results,
        ];
    }
}
