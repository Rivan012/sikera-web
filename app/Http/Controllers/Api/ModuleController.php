<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderModuleTopicsRequest;
use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\StoreModuleTopicRequest;
use App\Http\Requests\UpdateModuleTopicRequest;
use App\Models\EducationalModule;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Services\EvaluationEligibilityService;
use App\Services\ModuleBannerService;
use App\Services\ModuleExcelImportService;
use App\Services\ModuleMaterialService;
use App\Services\ModuleTopicPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ModuleController extends Controller
{
    /**
     * Daftar Semua Modul Pembelajaran
     */
    public function index(Request $request, EvaluationEligibilityService $eligibility)
    {
        $user = $request->user();
        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $preStatus = $eligibility->getPretestStatus($user);

        $moduleModels = EducationalModule::with('topics:id,educational_module_id')
            ->withCount('topics')
            ->orderBy('module_number')
            ->get();

        $accessMap = $eligibility->getModuleAccessMap($user, $moduleModels);

        $modules = $moduleModels->map(function ($mod) use ($posttestGate, $preStatus, $accessMap) {
            $access = $accessMap[$mod->id];
            $completedCount = $access['completed_topics'];

            return [
                'id' => $mod->id,
                'module_number' => $mod->module_number,
                'title' => $mod->title,
                'subtitle' => $mod->subtitle,
                'description' => $mod->description,
                'banner_image' => url("/api/v1/modules/{$mod->id}/banner"),
                'estimated_time' => $mod->estimated_time,
                'total_topics' => $mod->topics_count,
                'completed_topics' => $completedCount,
                'progress_percentage' => $mod->topics_count > 0 ? round(($completedCount / $mod->topics_count) * 100) : 0,
                'is_locked' => $access['is_locked'],
                'lock_reason' => $access['lock_reason'],
                'required_module_id' => $access['required_module_id'],
                'required_module_number' => $access['required_module_number'],
                'required_module_title' => $access['required_module_title'],
                'has_pretest' => $preStatus['has_completed_pretest'],
                'pretest_score' => $preStatus['score'],
                'all_topics_done' => $access['is_completed'],
                'has_posttest' => $posttestGate['has_completed_posttest'],
                'posttest_score' => $posttestGate['latest_posttest']['total_score'] ?? null,
                'n_gain' => $posttestGate['latest_posttest']['n_gain_score'] ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar modul berhasil dimuat.',
            'data' => [
                'modules' => $modules,
                'pretest_status' => $preStatus,
                'posttest_gate' => $posttestGate,
            ],
        ]);
    }

    /**
     * Detail Modul & Daftar Submateri
     */
    public function show(Request $request, $id, EvaluationEligibilityService $eligibility)
    {
        $user = $request->user();
        $module = EducationalModule::with([
            'topics' => fn ($query) => $query->orderBy('order_index')
                ->with([
                    'quiz' => fn ($quizQuery) => $quizQuery->withCount('questions'),
                    'video',
                ]),
        ])->findOrFail($id);

        $preStatus = $eligibility->getPretestStatus($user);
        $access = $eligibility->getModuleAccess($user, $module);

        $completedTopicIds = ModuleProgress::where('user_id', $user->id)
            ->whereIn('module_topic_id', $module->topics->pluck('id'))
            ->where('is_completed', true)
            ->pluck('module_topic_id')
            ->toArray();

        $topics = $module->topics->map(function ($tp) use ($completedTopicIds, $access, $module) {
            return [
                'id' => $tp->id,
                'topic_code' => $tp->topic_code,
                'title' => $tp->title,
                'order_index' => $tp->order_index,
                'has_pdf' => $tp->hasPdf(),
                'pdf_url' => $tp->hasPdf() ? url("/api/v1/modules/{$module->id}/topic/{$tp->id}/pdf") : null,
                'pdf_original_name' => $tp->pdf_original_name,
                'pdf_size' => $tp->pdf_size,
                'video' => $tp->hasPdf() && $tp->video ? [
                    'position' => $tp->video->position,
                    'youtube_video_id' => $tp->video->youtube_video_id,
                    'youtube_embed_url' => $tp->video->embedUrl(),
                    'description' => $tp->video->description,
                ] : null,
                'quiz' => $tp->hasPdf() && $tp->quiz ? [
                    'position' => $tp->quiz->position,
                    'total_questions' => $tp->quiz->questions_count,
                ] : null,
                'is_completed' => in_array($tp->id, $completedTopicIds),
                'is_locked' => $access['is_locked'],
            ];
        });

        $allTopicsDone = count($completedTopicIds) >= $module->topics->count() && $module->topics->count() > 0;
        $posttestGate = $eligibility->syncAllModulesCompletion($user);

        return response()->json([
            'success' => true,
            'message' => 'Detail modul berhasil dimuat.',
            'data' => [
                'module' => [
                    'id' => $module->id,
                    'module_number' => $module->module_number,
                    'title' => $module->title,
                    'subtitle' => $module->subtitle,
                    'description' => $module->description,
                    'banner_image' => url("/api/v1/modules/{$module->id}/banner"),
                    'estimated_time' => $module->estimated_time,
                    'pretest_score' => $preStatus['score'],
                ],
                'is_locked' => $access['is_locked'],
                'lock_reason' => $access['lock_reason'],
                'required_module_id' => $access['required_module_id'],
                'required_module_number' => $access['required_module_number'],
                'required_module_title' => $access['required_module_title'],
                'has_pretest' => $preStatus['has_completed_pretest'],
                'pretest_status' => $preStatus,
                'all_topics_done' => $allTopicsDone,
                'posttest_gate' => $posttestGate,
                'topics' => $topics,
            ],
        ]);
    }

    /**
     * Endpoint lama Pre-Test per modul (Digantikan oleh /api/v1/pretest terpadu 1x di awal)
     */
    public function getPretestQuestions(Request $request, $moduleId, EvaluationEligibilityService $eligibility): JsonResponse
    {
        return response()->json([
            'success' => false,
            'reason' => 'moved_to_global_pretest',
            'message' => 'Pre-Test kini dikerjakan satu kali di awal sebelum Modul 1 melalui endpoint /api/v1/pretest.',
            'redirect_endpoint' => '/api/v1/pretest',
            'data' => [
                'pretest_status' => $eligibility->getPretestStatus($request->user()),
            ],
        ], 410);
    }

    public function submitPretest(Request $request, $moduleId, EvaluationEligibilityService $eligibility): JsonResponse
    {
        return response()->json([
            'success' => false,
            'reason' => 'moved_to_global_pretest',
            'message' => 'Gunakan endpoint POST /api/v1/pretest untuk mengerjakan Pre-Test satu kali di awal.',
            'redirect_endpoint' => '/api/v1/pretest',
            'data' => [
                'pretest_status' => $eligibility->getPretestStatus($request->user()),
            ],
        ], 410);
    }

    /**
     * Membaca Submateri Modul (Konten HTML & Video)
     */
    public function readTopic(Request $request, $moduleId, $topicId, EvaluationEligibilityService $eligibility)
    {
        $user = $request->user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);

        if ($denied = $this->lockedModuleResponse($module, $eligibility->getModuleAccess($user, $module))) {
            return $denied;
        }

        // Tandai materi selesai dibaca & beri poin
        $progress = ModuleProgress::firstOrCreate(
            ['user_id' => $user->id, 'module_topic_id' => $topic->id],
            ['is_completed' => false]
        );

        $pointsAwarded = 0;
        if (! $progress->is_completed) {
            $progress->update(['is_completed' => true, 'completed_at' => now()]);
            $user->increment('points', 10);
            $pointsAwarded = 10;
        }

        $posttestGate = $eligibility->syncAllModulesCompletion($user);

        // Prev & Next navigation
        $allTopics = ModuleTopic::where('educational_module_id', $moduleId)->orderBy('order_index')->get();
        $currentIndex = $allTopics->search(fn ($t) => $t->id === $topic->id);
        $prevTopic = $currentIndex > 0 ? $allTopics[$currentIndex - 1] : null;
        $nextTopic = $currentIndex < $allTopics->count() - 1 ? $allTopics[$currentIndex + 1] : null;

        $completedCount = ModuleProgress::where('user_id', $user->id)
            ->whereIn('module_topic_id', $allTopics->pluck('id'))
            ->where('is_completed', true)
            ->count();

        $allTopicsCompleted = $completedCount >= $allTopics->count();

        return response()->json([
            'success' => true,
            'message' => 'Materi berhasil dimuat.',
            'data' => [
                'topic' => $this->formatTopicDetail($module, $topic),
                'module' => [
                    'id' => $module->id,
                    'module_number' => $module->module_number,
                    'title' => $module->title,
                ],
                'points_earned' => $pointsAwarded,
                'prev_topic_id' => $prevTopic ? $prevTopic->id : null,
                'next_topic_id' => $nextTopic ? $nextTopic->id : null,
                'all_topics_completed' => $allTopicsCompleted,
                'ready_for_posttest' => $posttestGate['is_posttest_unlocked'],
                'posttest_gate' => $posttestGate,
            ],
        ]);
    }

    /**
     * Streaming Berkas PDF Submateri (Flipbook Mobile / Web)
     */
    public function streamTopicPdf(
        Request $request,
        int $moduleId,
        int $topicId,
        ModuleTopicPdfService $pdfService,
        EvaluationEligibilityService $eligibility,
    ) {
        $user = $request->user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);

        if ($denied = $this->lockedModuleResponse($module, $eligibility->getModuleAccess($user, $module))) {
            return $denied;
        }

        if (! $pdfService->exists($topic->pdf_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas PDF subbab belum tersedia.',
            ], 404);
        }

        return $pdfService->streamResponse($topic, allowCors: true);
    }

    /**
     * Endpoint lama Post-Test per modul (Digantikan oleh /api/v1/posttest terpadu dengan jeda 3 hari)
     */
    public function getPosttestQuestions(Request $request, $moduleId, EvaluationEligibilityService $eligibility)
    {
        $gate = $eligibility->syncAllModulesCompletion($request->user());

        return response()->json([
            'success' => false,
            'reason' => 'moved_to_global_posttest',
            'message' => 'Post-Test kini bersifat terpadu dan terbuka 3 hari setelah seluruh modul selesai dipelajari melalui endpoint /api/v1/posttest.',
            'redirect_endpoint' => '/api/v1/posttest',
            'data' => [
                'posttest_gate' => $gate,
            ],
        ], 410);
    }

    public function submitPosttest(Request $request, $moduleId, EvaluationEligibilityService $eligibility)
    {
        $gate = $eligibility->syncAllModulesCompletion($request->user());

        return response()->json([
            'success' => false,
            'reason' => 'moved_to_global_posttest',
            'message' => 'Gunakan endpoint POST /api/v1/posttest setelah seluruh modul selesai dan jeda 3 hari terpenuhi.',
            'redirect_endpoint' => '/api/v1/posttest',
            'data' => [
                'posttest_gate' => $gate,
            ],
        ], 410);
    }

    /**
     * Buat Modul Edukasi & Subbab Pertama (Khusus Admin)
     */
    public function store(StoreModuleRequest $request, ModuleMaterialService $materialService): JsonResponse
    {
        $result = $materialService->createModuleWithFirstTopic(
            validated: $request->validated(),
            bannerFile: $request->file('banner_file'),
            bannerMode: (string) ($request->input('banner_mode') ?: 'auto'),
            bannerTheme: (string) ($request->input('banner_theme') ?: 'teal'),
        );

        $module = $result['module'];
        $topic = $result['topic'];

        return response()->json([
            'success' => true,
            'message' => 'Modul #'.$module->module_number.' ("'.$module->title.'") dan materi subbab pertama berhasil dipublikasikan.',
            'data' => [
                'module' => [
                    'id' => $module->id,
                    'module_number' => $module->module_number,
                    'title' => $module->title,
                    'subtitle' => $module->subtitle,
                    'description' => $module->description,
                    'banner_image' => url("/api/v1/modules/{$module->id}/banner"),
                    'estimated_time' => $module->estimated_time,
                    'pretest_score' => $pretestScore,
                ],
                'topic' => $this->formatTopicDetail($module, $topic),
            ],
        ], 201);
    }

    /**
     * Tambah Subbab Materi ke Modul (Khusus Admin)
     */
    public function storeTopic(StoreModuleTopicRequest $request, int $id, ModuleMaterialService $materialService): JsonResponse
    {
        $module = EducationalModule::find($id);
        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $topic = $materialService->createTopic($module, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Subbab '.$topic->topic_code.' berhasil ditambahkan ke Modul '.$module->module_number.'.',
            'data' => [
                'module_id' => $module->id,
                'topic' => $this->formatTopicDetail($module, $topic),
            ],
        ], 201);
    }

    /**
     * Perbarui Subbab Materi & Deskripsi Materi (Khusus Admin)
     */
    public function updateTopic(
        UpdateModuleTopicRequest $request,
        int $id,
        int $topicId,
        ModuleMaterialService $materialService,
    ): JsonResponse {
        $module = EducationalModule::find($id);
        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $topic = $materialService->updateTopic(
            topicId: $topicId,
            validated: $request->validated(),
            moduleId: $module->id,
            isPartial: $request->isMethod('PATCH'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Subbab '.$topic->topic_code.' ("'.$topic->title.'") berhasil diperbarui.',
            'data' => [
                'module_id' => $module->id,
                'topic' => $this->formatTopicDetail($module, $topic),
            ],
        ]);
    }

    /**
     * Hapus Subbab Materi (Khusus Admin)
     */
    public function destroyTopic(Request $request, int $id, int $topicId, ModuleMaterialService $materialService): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang memiliki hak akses untuk menghapus subbab materi.',
            ], 403);
        }

        $module = EducationalModule::find($id);
        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $topic = $materialService->deleteTopic($topicId, $module->id);

        return response()->json([
            'success' => true,
            'message' => 'Subbab '.$topic->topic_code.' ("'.$topic->title.'") berhasil dihapus.',
        ]);
    }

    /**
     * Urutkan Ulang Subbab Materi dalam Modul (Khusus Admin)
     */
    public function reorderTopics(
        ReorderModuleTopicsRequest $request,
        int $id,
        ModuleMaterialService $materialService,
    ): JsonResponse {
        $module = EducationalModule::find($id);
        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $topics = $materialService->reorderTopics($module, $request->validated('topic_ids'));

        return response()->json([
            'success' => true,
            'message' => 'Urutan subbab Modul '.$module->module_number.' berhasil diperbarui.',
            'data' => [
                'module_id' => $module->id,
                'topics' => $topics->map(fn (ModuleTopic $topic): array => [
                    ...$this->formatTopicDetail($module, $topic),
                    'order_index' => $topic->order_index,
                ])->values(),
            ],
        ]);
    }

    /**
     * @param  array{is_locked: bool, lock_reason: string|null, required_module_id: int|null, required_module_number: int|null}  $access
     */
    private function lockedModuleResponse(EducationalModule $module, array $access): ?JsonResponse
    {
        if (! $access['is_locked']) {
            return null;
        }

        if ($access['lock_reason'] === 'pretest_required') {
            return response()->json([
                'success' => false,
                'message' => 'Materi terkunci! Silakan selesaikan Pre-Test awal terlebih dahulu.',
                'requires_pretest' => true,
                'lock_reason' => 'pretest_required',
                'module_id' => $module->id,
            ], 403);
        }

        return response()->json([
            'success' => false,
            'message' => 'Modul '.$module->module_number.' masih terkunci! Selesaikan seluruh subbab pada Modul '.$access['required_module_number'].' terlebih dahulu.',
            'requires_previous_module' => true,
            'lock_reason' => 'previous_module_incomplete',
            'required_module_id' => $access['required_module_id'],
            'required_module_number' => $access['required_module_number'],
            'module_id' => $module->id,
        ], 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTopicDetail(EducationalModule $module, ModuleTopic $topic): array
    {
        $topic->loadMissing([
            'quiz' => fn ($query) => $query->withCount('questions'),
            'video',
        ]);

        return [
            'id' => $topic->id,
            'topic_code' => $topic->topic_code,
            'title' => $topic->title,
            'order_index' => $topic->order_index,
            'format' => $topic->hasPdf() ? 'pdf_flipbook' : 'html',
            'has_pdf' => $topic->hasPdf(),
            'pdf_url' => $topic->hasPdf() ? url("/api/v1/modules/{$module->id}/topic/{$topic->id}/pdf") : null,
            'pdf_original_name' => $topic->pdf_original_name,
            'pdf_size' => $topic->pdf_size,
            'content_html' => $topic->content_html,
            'video' => $topic->hasPdf() && $topic->video ? [
                'position' => $topic->video->position,
                'youtube_video_id' => $topic->video->youtube_video_id,
                'youtube_embed_url' => $topic->video->embedUrl(),
                'description' => $topic->video->description,
            ] : null,
            'quiz' => $topic->hasPdf() && $topic->quiz ? [
                'position' => $topic->quiz->position,
                'total_questions' => $topic->quiz->questions_count,
            ] : null,
        ];
    }

    /**
     * Hapus Modul Edukasi (Khusus Admin)
     */
    public function destroy(Request $request, $id, ModuleTopicPdfService $pdfService)
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang memiliki hak akses untuk menghapus modul edukasi.',
            ], 403);
        }

        $module = EducationalModule::with('topics:id,educational_module_id,pdf_path')->find($id);

        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $moduleNumber = $module->module_number;
        $title = $module->title;
        $pdfPaths = $module->topics->pluck('pdf_path')->filter()->all();

        // Hapus modul (bank soal Pre-Test dan Post-Test umum tetap dipertahankan)
        $module->delete();

        foreach ($pdfPaths as $path) {
            $pdfService->delete($path);
        }

        return response()->json([
            'success' => true,
            'message' => "Modul #{$moduleNumber} (\"{$title}\") beserta seluruh submateri berhasil dihapus.",
        ]);
    }

    /**
     * Unggah & Import Modul Edukasi via Excel (Khusus Admin)
     */
    public function importExcel(Request $request, ModuleExcelImportService $importService)
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang memiliki hak akses untuk mengimpor modul edukasi.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:15360'],
            'overwrite' => ['nullable'],
        ], [
            'excel_file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'excel_file.file' => 'Berkas yang diunggah tidak valid.',
            'excel_file.mimes' => 'File harus berformat Excel (.xlsx atau .xls).',
            'excel_file.max' => 'Ukuran file Excel maksimal 15 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi file gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $overwrite = $request->has('overwrite') ? filter_var($request->input('overwrite'), FILTER_VALIDATE_BOOLEAN) : true;
            $result = $importService->import($request->file('excel_file')->getRealPath(), $overwrite);

            return response()->json([
                'success' => true,
                'message' => 'File Excel modul edukasi berhasil diimpor.',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengimpor file Excel: '.$e->getMessage(),
            ], 400);
        }
    }

    /**
     * Endpoint API Streaming Banner Modul Edukasi (SVG / Raster dengan CORS Header)
     */
    public function getBanner(Request $request, $id, ModuleBannerService $bannerService)
    {
        $module = EducationalModule::where('id', $id)
            ->orWhere('module_number', $id)
            ->first();

        $moduleNumber = $module ? (int) $module->module_number : (int) $id;
        $title = $module ? $module->title : "Modul {$id}";
        $subtitle = $module ? $module->subtitle : null;

        // 1. Cek file custom jika tersimpan di database
        if ($module && $module->banner_image) {
            $cleaned = ltrim($module->banner_image, '/');
            $customPath = public_path($cleaned);
            if (file_exists($customPath) && is_file($customPath)) {
                $ext = strtolower(pathinfo($customPath, PATHINFO_EXTENSION));
                $mimeTypes = [
                    'jpg' => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'svg' => 'image/svg+xml',
                ];
                $mime = $mimeTypes[$ext] ?? (mime_content_type($customPath) ?: 'application/octet-stream');

                return response()->file($customPath, [
                    'Content-Type' => $mime,
                    'Access-Control-Allow-Origin' => '*',
                    'Access-Control-Allow-Methods' => 'GET, OPTIONS',
                    'Access-Control-Allow-Headers' => '*',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        // 2. Cek file banner bawaan di public/images/banners/banner-module-X.svg
        $defaultSvg = public_path("images/banners/banner-module-{$moduleNumber}.svg");
        if (file_exists($defaultSvg) && is_file($defaultSvg)) {
            return response()->file($defaultSvg, [
                'Content-Type' => 'image/svg+xml',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, OPTIONS',
                'Access-Control-Allow-Headers' => '*',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        // 3. Fallback generate SVG secara dinamis melalui ModuleBannerService
        $themeMap = [1 => 'teal', 2 => 'amber', 3 => 'rose', 4 => 'indigo'];
        $theme = $themeMap[$moduleNumber] ?? 'teal';
        $svg = $bannerService->generateSvgString($moduleNumber, $title, $subtitle, $theme);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => '*',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
