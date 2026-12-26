<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderModuleTopicsRequest;
use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\StoreModuleTopicRequest;
use App\Http\Requests\UpdateModuleBannerRequest;
use App\Http\Requests\UpdateModuleTopicRequest;
use App\Models\EducationalModule;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Services\ModuleBannerService;
use App\Services\ModuleExcelImportService;
use App\Services\ModuleMaterialService;
use App\Services\ModuleTopicPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AdminModuleApiController extends Controller
{
    public function index(): JsonResponse
    {
        $modules = EducationalModule::with([
            'topics' => fn ($query) => $query->orderBy('order_index'),
            'topics.quiz.questions',
            'topics.videos',
        ])
            ->orderBy('module_number')
            ->get();

        $totalTopics = $modules->sum(fn (EducationalModule $module): int => $module->topics->count());
        $pdfTopicsCount = $modules->sum(
            fn (EducationalModule $module): int => $module->topics->filter(fn (ModuleTopic $topic): bool => $topic->hasPdf())->count()
        );

        return response()->json([
            'success' => true,
            'message' => 'Daftar modul admin berhasil dimuat.',
            'data' => [
                'modules' => $modules->map(fn (EducationalModule $module): array => $this->formatAdminModule($module))->values(),
                'total_topics' => $totalTopics,
                'pdf_topics_count' => $pdfTopicsCount,
                'next_module_number' => ((int) $modules->max('module_number')) + 1,
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $module = EducationalModule::with([
            'topics' => fn ($query) => $query->orderBy('order_index'),
            'topics.quiz.questions',
            'topics.videos',
        ])->find($id);

        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail modul admin berhasil dimuat.',
            'data' => [
                'module' => $this->formatAdminModule($module),
            ],
        ]);
    }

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
                    'raw_banner_image' => $module->banner_image,
                    'estimated_time' => $module->estimated_time,
                ],
                'topic' => $this->formatTopicDetail($module, $topic),
            ],
        ], 201);
    }

    public function destroy(int $id, ModuleTopicPdfService $pdfService): JsonResponse
    {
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

        $module->delete();

        foreach ($pdfPaths as $path) {
            $pdfService->delete($path);
        }

        return response()->json([
            'success' => true,
            'message' => "Modul #{$moduleNumber} (\"{$title}\") beserta seluruh submateri berhasil dihapus.",
        ]);
    }

    public function downloadTemplate(): BinaryFileResponse|JsonResponse
    {
        $filePath = public_path('templates/format_modul_sikera.xlsx');

        if (! file_exists($filePath)) {
            return response()->json([
                'success' => false,
                'message' => 'File template format modul Excel belum ditemukan.',
            ], 404);
        }

        return response()->download($filePath, 'Format_Modul_Edukasi_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(Request $request, ModuleExcelImportService $importService): JsonResponse
    {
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
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengimpor file Excel: '.$e->getMessage(),
            ], 400);
        }
    }

    public function previewBannerSvg(Request $request, ModuleBannerService $bannerService): Response
    {
        $number = (int) $request->query('number', 1);
        $title = (string) $request->query('title', 'Judul Modul Edukasi');
        $subtitle = $request->query('subtitle');
        $theme = (string) $request->query('theme', 'teal');

        $svg = $bannerService->generateSvgString($number, $title, is_string($subtitle) ? $subtitle : null, $theme);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    public function updateBanner(
        UpdateModuleBannerRequest $request,
        int $id,
        ModuleBannerService $bannerService,
    ): JsonResponse {
        $module = EducationalModule::find($id);

        if (! $module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul edukasi tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validated();

        $bannerPath = $bannerService->handleBanner(
            moduleNumber: (int) $module->module_number,
            title: $module->title,
            subtitle: $module->subtitle,
            uploadedFile: $request->file('banner_file'),
            manualUrl: $validated['banner_image'] ?? null,
            bannerMode: (string) ($validated['banner_mode'] ?? 'auto'),
            colorTheme: (string) ($validated['banner_theme'] ?? 'teal'),
        );

        $module->update(['banner_image' => $bannerPath]);

        return response()->json([
            'success' => true,
            'message' => 'Banner Modul #'.$module->module_number.' berhasil diperbarui.',
            'data' => [
                'module' => [
                    'id' => $module->id,
                    'module_number' => $module->module_number,
                    'title' => $module->title,
                    'banner_image' => url("/api/v1/modules/{$module->id}/banner"),
                    'raw_banner_image' => $module->banner_image,
                ],
            ],
        ]);
    }

    public function storeTopic(
        StoreModuleTopicRequest $request,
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

    public function destroyTopic(int $id, int $topicId, ModuleMaterialService $materialService): JsonResponse
    {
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
     * @return array<string, mixed>
     */
    private function formatAdminModule(EducationalModule $module): array
    {
        return [
            'id' => $module->id,
            'module_number' => $module->module_number,
            'title' => $module->title,
            'subtitle' => $module->subtitle,
            'description' => $module->description,
            'banner_image' => url("/api/v1/modules/{$module->id}/banner"),
            'raw_banner_image' => $module->banner_image,
            'estimated_time' => $module->estimated_time,
            'total_topics' => $module->topics->count(),
            'topics' => $module->topics->map(function (ModuleTopic $topic) use ($module): array {
                $videos = $topic->videos->map(fn (ModuleTopicVideo $video): array => [
                    'id' => $video->id,
                    'position' => $video->position,
                    'youtube_video_id' => $video->youtube_video_id,
                    'youtube_embed_url' => $video->embedUrl(),
                    'description' => $video->description,
                    'order_index' => $video->order_index,
                ])->values()->all();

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
                    'pdf_size_label' => $topic->formattedPdfSize(),
                    'video' => $videos[0] ?? null,
                    'videos' => $videos,
                    'quiz' => $topic->quiz ? [
                        'id' => $topic->quiz->id,
                        'position' => $topic->quiz->position,
                        'total_questions' => $topic->quiz->questions->count(),
                        'questions' => $topic->quiz->questions->map(fn ($question): array => [
                            'id' => $question->id,
                            'question_text' => $question->question_text,
                            'options' => $question->options,
                            'correct_answer' => $question->correct_answer,
                            'explanation' => $question->explanation,
                        ])->values(),
                    ] : null,
                ];
            })->values(),
        ];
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
