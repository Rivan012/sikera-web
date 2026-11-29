<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTestQuestionRequest;
use App\Models\TestQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminTestQuestionApiController extends Controller
{
    private function ensureAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang berhak mengelola bank soal evaluasi.',
            ], 403);
        }

        return null;
    }

    private function payload(Request $request, ?TestQuestion $question = null): array
    {
        $options = $request->input('options');
        if (is_array($options)) {
            $options = TestQuestion::normalizeOptions($options);
        }

        $correctAnswer = $request->input('correct_answer');

        return [
            ...$request->all(),
            'options' => $options ?? StoreTestQuestionRequest::legacyOptions($request) ?? $question?->options,
            'correct_answer' => is_string($correctAnswer) ? strtoupper(trim($correctAnswer)) : $correctAnswer,
        ];
    }

    public function indexPretest(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $moduleNumber = $request->query('module_number');
        $questions = TestQuestion::preTest()
            ->when($moduleNumber !== null && $moduleNumber !== '', fn ($q) => $q->where('module_target', (int) $moduleNumber))
            ->orderBy('module_target')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar soal Pre-Test berhasil dimuat.',
            'data' => [
                'questions' => $questions,
            ],
        ]);
    }

    public function storePretest(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $data = $this->payload($request);

        $validator = Validator::make($data, [
            'module_target' => ['required', 'integer', 'exists:educational_modules,module_number'],
            ...StoreTestQuestionRequest::QUESTION_RULES,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi soal Pre-Test gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $question = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => (int) $validated['module_target'],
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Pre-Test berhasil ditambahkan.',
            'data' => ['question' => $question],
        ], 201);
    }

    public function updatePretest(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $question = TestQuestion::preTest()->find($id);
        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Soal Pre-Test tidak ditemukan.'], 404);
        }

        $data = $this->payload($request, $question);

        $validator = Validator::make($data, [
            'module_target' => ['required', 'integer', 'exists:educational_modules,module_number'],
            ...StoreTestQuestionRequest::QUESTION_RULES,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi soal Pre-Test gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $question->update([
            'module_target' => (int) $validated['module_target'],
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Pre-Test berhasil diperbarui.',
            'data' => ['question' => $question->fresh()],
        ]);
    }

    public function destroyPretest(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $question = TestQuestion::preTest()->find($id);
        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Soal Pre-Test tidak ditemukan.'], 404);
        }

        $question->delete();

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Pre-Test berhasil dihapus.',
        ]);
    }

    public function indexPosttest(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $questions = TestQuestion::postTest()->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar soal Post-Test berhasil dimuat.',
            'data' => [
                'questions' => $questions,
            ],
        ]);
    }

    public function storePosttest(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $data = $this->payload($request);

        $validator = Validator::make($data, [
            ...StoreTestQuestionRequest::QUESTION_RULES,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi soal Post-Test gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $question = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Post-Test berhasil ditambahkan.',
            'data' => ['question' => $question],
        ], 201);
    }

    public function updatePosttest(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $question = TestQuestion::postTest()->find($id);
        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Soal Post-Test tidak ditemukan.'], 404);
        }

        $data = $this->payload($request, $question);

        $validator = Validator::make($data, [
            ...StoreTestQuestionRequest::QUESTION_RULES,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi soal Post-Test gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $question->update([
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Post-Test berhasil diperbarui.',
            'data' => ['question' => $question->fresh()],
        ]);
    }

    public function destroyPosttest(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $question = TestQuestion::postTest()->find($id);
        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Soal Post-Test tidak ditemukan.'], 404);
        }

        $question->delete();

        return response()->json([
            'success' => true,
            'message' => 'Butir soal Post-Test berhasil dihapus.',
        ]);
    }
}
