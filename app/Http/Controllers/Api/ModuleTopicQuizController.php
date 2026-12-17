<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreModuleTopicQuizAttemptRequest;
use App\Http\Requests\StoreModuleTopicQuizRequest;
use App\Models\EvaluationResponse;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Models\ModuleTopicQuizAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleTopicQuizController extends Controller
{
    public function showForStudent(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        $topic = $this->findTopic($moduleId, $topicId);

        if ($denied = $this->pretestDenial($request, $topic)) {
            return $denied;
        }

        if (! $topic->hasPdf()) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis hanya tersedia untuk materi PDF.',
            ], 404);
        }

        $quiz = $topic->quiz()->with('questions')->first();

        if (! $quiz) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis untuk materi ini belum tersedia.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kuis materi berhasil dimuat.',
            'data' => [
                'quiz' => [
                    'id' => $quiz->id,
                    'position' => $quiz->position,
                    'total_questions' => $quiz->questions->count(),
                    'questions' => $quiz->questions->map(fn ($question): array => [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'options' => $question->options,
                    ])->values(),
                ],
            ],
        ]);
    }

    public function submitAttempt(
        StoreModuleTopicQuizAttemptRequest $request,
        int $moduleId,
        int $topicId,
    ): JsonResponse {
        $topic = $this->findTopic($moduleId, $topicId);

        if ($denied = $this->pretestDenial($request, $topic)) {
            return $denied;
        }

        if (! $topic->hasPdf()) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis hanya tersedia untuk materi PDF.',
            ], 404);
        }

        $quiz = $topic->quiz()->with('questions')->first();

        if (! $quiz) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis untuk materi ini belum tersedia.',
            ], 404);
        }

        $answers = $request->validated('answers');
        $questionIds = $quiz->questions->pluck('id')->map(fn (int $id): string => (string) $id)->all();
        $answerIds = array_map('strval', array_keys($answers));
        sort($questionIds, SORT_STRING);
        sort($answerIds, SORT_STRING);

        if ($answerIds !== $questionIds) {
            throw ValidationException::withMessages([
                'answers' => 'Jawaban harus dikirim untuk setiap soal kuis yang tersedia.',
            ]);
        }

        $correctAnswers = 0;
        $results = $quiz->questions->map(function ($question) use ($answers, &$correctAnswers): array {
            $selectedAnswer = $answers[$question->id] ?? $answers[(string) $question->id];
            $isCorrect = $selectedAnswer === $question->correct_answer;

            if ($isCorrect) {
                $correctAnswers++;
            }

            if (! in_array($selectedAnswer, array_column($question->options, 'label'), true)) {
                throw ValidationException::withMessages([
                    'answers.'.$question->id => 'Pilih jawaban yang tersedia untuk soal ini.',
                ]);
            }

            return [
                'question_id' => $question->id,
                'selected_answer' => $selectedAnswer,
                'correct_answer' => $question->correct_answer,
                'is_correct' => $isCorrect,
                'explanation' => $question->explanation,
            ];
        })->values();

        $totalQuestions = $quiz->questions->count();
        $score = $totalQuestions > 0 ? (int) round(($correctAnswers / $totalQuestions) * 100) : 0;

        $attempt = ModuleTopicQuizAttempt::create([
            'module_topic_quiz_id' => $quiz->id,
            'user_id' => $request->user()->id,
            'answers' => $answers,
            'correct_answers' => $correctAnswers,
            'total_questions' => $totalQuestions,
            'score' => $score,
            'submitted_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Jawaban kuis berhasil disimpan.',
            'data' => [
                'attempt_id' => $attempt->id,
                'correct_answers' => $correctAnswers,
                'total_questions' => $totalQuestions,
                'score' => $score,
                'results' => $results,
            ],
        ]);
    }

    public function showForAdmin(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $topic = $this->findTopic($moduleId, $topicId);
        $quiz = $topic->quiz()->with('questions')->first();

        if (! $quiz) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis untuk materi ini belum tersedia.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kuis materi berhasil dimuat.',
            'data' => [
                'quiz' => $this->formatAdminQuiz($quiz),
            ],
        ]);
    }

    public function saveForAdmin(StoreModuleTopicQuizRequest $request, int $moduleId, int $topicId): JsonResponse
    {
        $topic = $this->findTopic($moduleId, $topicId);

        if (! $topic->hasPdf()) {
            throw ValidationException::withMessages([
                'topic_id' => 'Kuis hanya dapat ditambahkan ke materi PDF.',
            ]);
        }

        $validated = $request->validated();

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

        $wasCreated = ! $topic->quiz()->exists();

        $quiz = DB::transaction(function () use ($topic, $validated): ModuleTopicQuiz {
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

        return response()->json([
            'success' => true,
            'message' => $wasCreated ? 'Kuis materi berhasil dibuat.' : 'Kuis materi berhasil diperbarui.',
            'data' => [
                'quiz' => $this->formatAdminQuiz($quiz),
            ],
        ], $wasCreated ? 201 : 200);
    }

    public function destroyForAdmin(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $quiz = $this->findTopic($moduleId, $topicId)->quiz()->first();

        if (! $quiz) {
            return response()->json([
                'success' => false,
                'message' => 'Kuis untuk materi ini belum tersedia.',
            ], 404);
        }

        $quiz->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kuis materi berhasil dihapus.',
        ]);
    }

    private function findTopic(int $moduleId, int $topicId): ModuleTopic
    {
        return ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);
    }

    private function pretestDenial(Request $request, ModuleTopic $topic): ?JsonResponse
    {
        $user = $request->user();
        $topic->loadMissing('module');

        $hasPretest = $user->isAdmin() || EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->where(function ($query) use ($topic): void {
                $query->where('module_number', $topic->module->module_number)
                    ->orWhereNull('module_number');
            })
            ->exists();

        if ($hasPretest) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Materi terkunci! Silakan selesaikan Pre-Test Modul '.$topic->module->module_number.' terlebih dahulu.',
            'requires_pretest' => true,
            'module_id' => $topic->module->id,
        ], 403);
    }

    private function ensureAdmin(Request $request): ?JsonResponse
    {
        if ($request->user()?->isAdmin()) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Hanya admin yang berhak mengelola kuis materi.',
        ], 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAdminQuiz(ModuleTopicQuiz $quiz): array
    {
        return [
            'id' => $quiz->id,
            'position' => $quiz->position,
            'total_questions' => $quiz->questions->count(),
            'questions' => $quiz->questions->map(fn ($question): array => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'options' => $question->options,
                'correct_answer' => $question->correct_answer,
                'explanation' => $question->explanation,
            ])->values(),
        ];
    }
}
