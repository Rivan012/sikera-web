<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreModuleTopicQuizAttemptRequest;
use App\Http\Requests\StoreModuleTopicQuizRequest;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Services\EvaluationEligibilityService;
use App\Services\ModuleTopicQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        ModuleTopicQuizService $quizService,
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

        $result = $quizService->submitAttempt($quiz, $request->user(), $request->validated('answers'));

        return response()->json([
            'success' => true,
            'message' => 'Jawaban kuis berhasil disimpan.',
            'data' => [
                'attempt_id' => $result['attempt']->id,
                'correct_answers' => $result['attempt']->correct_answers,
                'total_questions' => $result['attempt']->total_questions,
                'score' => $result['attempt']->score,
                'results' => $result['results'],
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

    public function saveForAdmin(
        StoreModuleTopicQuizRequest $request,
        int $moduleId,
        int $topicId,
        ModuleTopicQuizService $quizService,
    ): JsonResponse {
        $topic = $this->findTopic($moduleId, $topicId);
        $validated = $request->validated();
        $wasCreated = ! $topic->quiz()->exists();
        $quiz = $quizService->saveQuiz($topic, $validated);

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
        $access = app(EvaluationEligibilityService::class)->getModuleAccess($user, $topic->module);

        if (! $access['is_locked']) {
            return null;
        }

        if ($access['lock_reason'] === 'pretest_required') {
            return response()->json([
                'success' => false,
                'message' => 'Materi terkunci! Silakan selesaikan Pre-Test awal terlebih dahulu.',
                'requires_pretest' => true,
                'lock_reason' => 'pretest_required',
                'module_id' => $topic->module->id,
            ], 403);
        }

        return response()->json([
            'success' => false,
            'message' => 'Modul '.$topic->module->module_number.' masih terkunci! Selesaikan seluruh subbab pada Modul '.$access['required_module_number'].' terlebih dahulu.',
            'requires_previous_module' => true,
            'lock_reason' => 'previous_module_incomplete',
            'required_module_id' => $access['required_module_id'],
            'required_module_number' => $access['required_module_number'],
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
