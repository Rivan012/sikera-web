<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTestQuestionRequest;
use App\Models\TestQuestion;
use App\Services\TestQuestionExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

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

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, ?TestQuestion $question = null): array
    {
        return StoreTestQuestionRequest::normalizePayload($request->all(), $request, $question);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $extraRules
     */
    private function makeValidator(array $data, array $extraRules = []): \Illuminate\Validation\Validator
    {
        $format = is_string($data['answer_format'] ?? null) ? $data['answer_format'] : null;

        $validator = Validator::make(
            $data,
            [
                ...$extraRules,
                ...StoreTestQuestionRequest::rulesForFormat($format),
            ],
            StoreTestQuestionRequest::defaultMessages()
        );

        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($data): void {
            StoreTestQuestionRequest::validateLikertPoints($validator, $data);
        });

        return $validator;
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

        $validator = $this->makeValidator($data, [
            'module_target' => ['required', 'integer', 'exists:educational_modules,module_number'],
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
            'answer_format' => $validated['answer_format'],
            'module_target' => (int) $validated['module_target'],
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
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

        $validator = $this->makeValidator($data, [
            'module_target' => ['required', 'integer', 'exists:educational_modules,module_number'],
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
            'answer_format' => $validated['answer_format'],
            'module_target' => (int) $validated['module_target'],
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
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

        $validator = $this->makeValidator($data);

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
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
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

        $validator = $this->makeValidator($data);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi soal Post-Test gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $question->update([
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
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

    public function downloadPretestTemplate(Request $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $filePath = public_path('templates/format_soal_pretest_sikera.xlsx');
        if (! file_exists($filePath)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas template soal Pre-Test Excel belum tersedia.',
            ], 404);
        }

        return response()->download($filePath, 'Format_Soal_Pretest_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPretest(Request $request, TestQuestionExcelImportService $importService): JsonResponse
    {
        return $this->handleApiImport($request, $importService, TestQuestion::TYPE_PRETEST, 'Pre-Test');
    }

    public function downloadPosttestTemplate(Request $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $filePath = public_path('templates/format_soal_posttest_sikera.xlsx');
        if (! file_exists($filePath)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas template soal Post-Test Excel belum tersedia.',
            ], 404);
        }

        return response()->download($filePath, 'Format_Soal_Posttest_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPosttest(Request $request, TestQuestionExcelImportService $importService): JsonResponse
    {
        return $this->handleApiImport($request, $importService, TestQuestion::TYPE_POSTTEST, 'Post-Test');
    }

    private function handleApiImport(
        Request $request,
        TestQuestionExcelImportService $importService,
        string $questionType,
        string $label,
    ): JsonResponse {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $input = $request->all();
        if ($request->has('overwrite')) {
            $parsedOverwrite = filter_var($request->input('overwrite'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsedOverwrite !== null) {
                $input['overwrite'] = $parsedOverwrite;
            }
        }
        if ($request->has('default_module_target') && trim((string) $request->input('default_module_target')) === '') {
            $input['default_module_target'] = null;
        }

        $validator = Validator::make($input, [
            'excel_file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'overwrite' => ['nullable', 'boolean'],
            'default_module_target' => ['nullable', 'integer', 'exists:educational_modules,module_number'],
        ], [
            'excel_file.required' => 'Pilih berkas Excel (.xlsx) terlebih dahulu.',
            'excel_file.file' => 'Berkas yang diunggah tidak valid.',
            'excel_file.mimes' => 'Berkas soal harus berformat Excel (.xlsx).',
            'excel_file.max' => 'Ukuran berkas Excel maksimal 10 MB.',
            'overwrite.boolean' => 'Pilihan perbarui soal duplikat harus bernilai benar atau salah.',
            'default_module_target.integer' => 'Nomor modul sasaran bawaan harus berupa angka bulat.',
            'default_module_target.exists' => 'Modul sasaran bawaan tidak ditemukan.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => "Validasi berkas soal {$label} gagal.",
                'errors' => $validator->errors(),
            ], 422);
        }

        $overwrite = array_key_exists('overwrite', $input) ? (bool) $input['overwrite'] : true;
        $defaultModule = isset($input['default_module_target']) && $input['default_module_target'] !== null
            ? (int) $input['default_module_target']
            : null;

        try {
            $result = $importService->import(
                filePath: $request->file('excel_file')->getRealPath(),
                questionType: $questionType,
                overwriteExisting: $overwrite,
                defaultModuleTarget: $questionType === TestQuestion::TYPE_PRETEST ? $defaultModule : null,
            );

            return response()->json([
                'success' => true,
                'message' => "Berkas soal {$label} berhasil diimpor.",
                'data' => $result,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => "Validasi isi berkas soal {$label} gagal.",
                'errors' => $e->errors(),
            ], 422);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses berkas Excel: '.$e->getMessage(),
            ], 400);
        }
    }
}
