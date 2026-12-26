<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EducationalModule;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Services\EvaluationEligibilityService;
use App\Services\ModuleBannerService;
use App\Services\ModuleTopicPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    /**
     * Daftar Semua Modul Pembelajaran
     */
    public function index(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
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
    public function show(Request $request, $id, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $module = EducationalModule::with([
            'topics' => fn ($query) => $query->orderBy('order_index')
                ->with([
                    'quiz' => fn ($quizQuery) => $quizQuery->withCount('questions'),
                    'videos',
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
            $videos = $tp->hasPdf()
                ? $tp->videos->map(fn (ModuleTopicVideo $video): array => [
                    'id' => $video->id,
                    'position' => $video->position,
                    'youtube_video_id' => $video->youtube_video_id,
                    'youtube_embed_url' => $video->embedUrl(),
                    'description' => $video->description,
                    'order_index' => $video->order_index,
                ])->values()->all()
                : [];

            return [
                'id' => $tp->id,
                'topic_code' => $tp->topic_code,
                'title' => $tp->title,
                'order_index' => $tp->order_index,
                'has_pdf' => $tp->hasPdf(),
                'pdf_url' => $tp->hasPdf() ? url("/api/v1/modules/{$module->id}/topic/{$tp->id}/pdf") : null,
                'pdf_original_name' => $tp->pdf_original_name,
                'pdf_size' => $tp->pdf_size,
                'video' => $videos[0] ?? null,
                'videos' => $videos,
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
     * Membaca Submateri Modul (Konten HTML & PDF Flipbook)
     */
    public function readTopic(Request $request, $moduleId, $topicId, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);

        if ($denied = $this->lockedModuleResponse($module, $eligibility->getModuleAccess($user, $module))) {
            return $denied;
        }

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
    public function getPosttestQuestions(Request $request, $moduleId, EvaluationEligibilityService $eligibility): JsonResponse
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

    public function submitPosttest(Request $request, $moduleId, EvaluationEligibilityService $eligibility): JsonResponse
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
            'videos',
        ]);

        $videos = $topic->hasPdf()
            ? $topic->videos->map(fn (ModuleTopicVideo $video): array => [
                'id' => $video->id,
                'position' => $video->position,
                'youtube_video_id' => $video->youtube_video_id,
                'youtube_embed_url' => $video->embedUrl(),
                'description' => $video->description,
                'order_index' => $video->order_index,
            ])->values()->all()
            : [];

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
            'video' => $videos[0] ?? null,
            'videos' => $videos,
            'quiz' => $topic->hasPdf() && $topic->quiz ? [
                'position' => $topic->quiz->position,
                'total_questions' => $topic->quiz->questions_count,
            ] : null,
        ];
    }
}
