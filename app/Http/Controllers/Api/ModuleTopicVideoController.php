<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddModuleTopicVideoRequest;
use App\Http\Requests\StoreModuleTopicVideoRequest;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Services\EvaluationEligibilityService;
use App\Services\ModuleTopicVideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleTopicVideoController extends Controller
{
    public function showForStudent(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        $topic = $this->findTopic($moduleId, $topicId);

        if ($denied = $this->accessDenial($request, $topic)) {
            return $denied;
        }

        if (! $topic->hasPdf()) {
            return response()->json([
                'success' => false,
                'message' => 'Video hanya tersedia untuk materi PDF.',
            ], 404);
        }

        $videos = $topic->videos()->get();

        if ($videos->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Video untuk materi ini belum tersedia.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Video materi berhasil dimuat.',
            'data' => [
                'video' => $this->formatVideo($videos->first()),
                'videos' => $videos->map(fn (ModuleTopicVideo $video): array => $this->formatVideo($video))->values(),
            ],
        ]);
    }

    public function showForAdmin(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $topic = $this->findTopic($moduleId, $topicId);
        $videos = $topic->videos()->get();

        if ($videos->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Video untuk materi ini belum tersedia.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Video materi berhasil dimuat.',
            'data' => [
                'video' => $this->formatVideo($videos->first()),
                'videos' => $videos->map(fn (ModuleTopicVideo $video): array => $this->formatVideo($video))->values(),
            ],
        ]);
    }

    public function saveForAdmin(
        StoreModuleTopicVideoRequest $request,
        int $moduleId,
        int $topicId,
        ModuleTopicVideoService $videoService,
    ): JsonResponse {
        $topic = $this->findTopic($moduleId, $topicId);
        $wasCreated = ! $topic->videos()->exists();
        $videos = $videoService->saveVideos($topic, $request->normalizedVideos());

        return response()->json([
            'success' => true,
            'message' => $wasCreated ? 'Video materi berhasil ditambahkan.' : 'Video materi berhasil diperbarui.',
            'data' => [
                'video' => $this->formatVideo($videos->first()),
                'videos' => $videos->map(fn (ModuleTopicVideo $video): array => $this->formatVideo($video))->values(),
            ],
        ], $wasCreated ? 201 : 200);
    }

    public function storeForAdmin(
        AddModuleTopicVideoRequest $request,
        int $moduleId,
        int $topicId,
        ModuleTopicVideoService $videoService,
    ): JsonResponse {
        $topic = $this->findTopic($moduleId, $topicId);
        $video = $videoService->addVideo($topic, $request->validated());
        $videos = $topic->videos()->get();

        return response()->json([
            'success' => true,
            'message' => 'Video materi berhasil ditambahkan.',
            'data' => [
                'video' => $this->formatVideo($video),
                'videos' => $videos->map(fn (ModuleTopicVideo $item): array => $this->formatVideo($item))->values(),
            ],
        ], 201);
    }

    public function destroyForAdmin(Request $request, int $moduleId, int $topicId): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $topic = $this->findTopic($moduleId, $topicId);
        $deleted = $topic->videos()->delete();

        if ($deleted === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Video untuk materi ini belum tersedia.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Video materi berhasil dihapus.',
        ]);
    }

    public function destroyItemForAdmin(
        Request $request,
        int $moduleId,
        int $topicId,
        int $videoId,
        ModuleTopicVideoService $videoService,
    ): JsonResponse {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $topic = $this->findTopic($moduleId, $topicId);
        $exists = $topic->videos()->whereKey($videoId)->exists();

        if (! $exists) {
            return response()->json([
                'success' => false,
                'message' => 'Video materi tidak ditemukan.',
            ], 404);
        }

        $videoService->deleteVideo($topic, $videoId);
        $remaining = $topic->videos()->get();

        return response()->json([
            'success' => true,
            'message' => 'Video materi berhasil dihapus.',
            'data' => [
                'video' => $remaining->first() ? $this->formatVideo($remaining->first()) : null,
                'videos' => $remaining->map(fn (ModuleTopicVideo $video): array => $this->formatVideo($video))->values(),
            ],
        ]);
    }

    private function findTopic(int $moduleId, int $topicId): ModuleTopic
    {
        return ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);
    }

    private function accessDenial(Request $request, ModuleTopic $topic): ?JsonResponse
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
            'message' => 'Hanya admin yang berhak mengelola video materi.',
        ], 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatVideo(ModuleTopicVideo $video): array
    {
        return [
            'id' => $video->id,
            'position' => $video->position,
            'youtube_video_id' => $video->youtube_video_id,
            'youtube_embed_url' => $video->embedUrl(),
            'description' => $video->description,
            'order_index' => $video->order_index,
        ];
    }
}
