<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReorderModuleTopicsRequest;
use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\StoreModuleTopicQuizRequest;
use App\Http\Requests\StoreModuleTopicRequest;
use App\Http\Requests\StoreModuleTopicVideoRequest;
use App\Http\Requests\UpdateModuleTopicRequest;
use App\Models\EducationalModule;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Services\ModuleBannerService;
use App\Services\ModuleExcelImportService;
use App\Services\ModuleMaterialService;
use App\Services\ModuleTopicPdfService;
use App\Services\ModuleTopicQuizService;
use App\Services\ModuleTopicVideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AdminModuleController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan modul.');
        }
    }

    public function index(): InertiaResponse
    {
        $this->authorizeAdmin();

        $modules = EducationalModule::with([
            'topics' => fn ($q) => $q->orderBy('order_index'),
            'topics.quiz.questions',
            'topics.videos',
        ])
            ->orderBy('module_number')
            ->get();

        $totalTopics = $modules->sum(fn (EducationalModule $m): int => $m->topics->count());
        $pdfTopicsCount = $modules->sum(
            fn (EducationalModule $m): int => $m->topics->filter(fn (ModuleTopic $t): bool => $t->hasPdf())->count()
        );

        $moduleItems = $modules->map(fn (EducationalModule $m): array => [
            'id' => $m->id,
            'module_number' => $m->module_number,
            'title' => $m->title,
            'subtitle' => $m->subtitle,
            'description' => $m->description,
            'banner_image' => $m->banner_image ?: '/images/banners/banner-module-'.(($m->module_number % 4) ?: 4).'.svg',
            'raw_banner_image' => $m->banner_image,
            'estimated_time' => $m->estimated_time,
            'topics' => $m->topics->map(fn (ModuleTopic $tp): array => [
                'id' => $tp->id,
                'topic_code' => $tp->topic_code,
                'title' => $tp->title,
                'order_index' => $tp->order_index,
                'has_pdf' => $tp->hasPdf(),
                'pdf_original_name' => $tp->pdf_original_name,
                'pdf_size_label' => $tp->formattedPdfSize(),
                'video' => $tp->videos->first() ? [
                    'id' => $tp->videos->first()->id,
                    'position' => $tp->videos->first()->position,
                    'youtube_video_id' => $tp->videos->first()->youtube_video_id,
                    'description' => $tp->videos->first()->description,
                    'order_index' => $tp->videos->first()->order_index,
                ] : null,
                'videos' => $tp->videos->map(fn (ModuleTopicVideo $video): array => [
                    'id' => $video->id,
                    'position' => $video->position,
                    'youtube_video_id' => $video->youtube_video_id,
                    'description' => $video->description,
                    'order_index' => $video->order_index,
                ])->values(),
                'quiz' => $tp->quiz ? [
                    'position' => $tp->quiz->position,
                    'questions' => $tp->quiz->questions->map(fn ($question): array => [
                        'question_text' => $question->question_text,
                        'options' => $question->options,
                        'correct_answer' => $question->correct_answer,
                        'explanation' => $question->explanation,
                    ])->values(),
                ] : null,
            ]),
        ]);

        return Inertia::render('Admin/Modules/Index', [
            'modules' => $moduleItems,
            'totalTopics' => $totalTopics,
            'pdfTopicsCount' => $pdfTopicsCount,
            'nextModuleNumber' => ((int) $modules->max('module_number')) + 1,
        ]);
    }

    public function store(
        StoreModuleRequest $request,
        ModuleMaterialService $materialService,
    ): RedirectResponse {
        $result = $materialService->createModuleWithFirstTopic(
            validated: $request->validated(),
            bannerFile: $request->file('banner_file'),
            bannerMode: (string) ($request->input('banner_mode') ?: 'auto'),
            bannerTheme: (string) ($request->input('banner_theme') ?: 'teal'),
        );
        $module = $result['module'];

        return redirect()->route('admin.modules.index')
            ->with('success', 'Modul #'.$module->module_number.' ("'.$module->title.'") dan materi subbab pertama berhasil dipublikasikan.');
    }

    public function updateBanner(Request $request, int $id, ModuleBannerService $bannerService): RedirectResponse
    {
        $this->authorizeAdmin();

        $module = EducationalModule::findOrFail($id);

        $validated = $request->validate([
            'banner_mode' => 'nullable|string|in:auto,upload,url',
            'banner_image' => 'nullable|string|max:500',
            'banner_file' => 'nullable|file|mimes:jpeg,png,jpg,gif,svg,webp|max:5120',
            'banner_theme' => 'nullable|string|in:teal,amber,rose,indigo,emerald,purple',
        ]);

        $bannerPath = $bannerService->handleBanner(
            moduleNumber: (int) $module->module_number,
            title: $module->title,
            subtitle: $module->subtitle,
            uploadedFile: $request->file('banner_file'),
            manualUrl: $validated['banner_image'] ?? null,
            bannerMode: $request->input('banner_mode', 'auto'),
            colorTheme: $request->input('banner_theme', 'teal')
        );

        $module->update(['banner_image' => $bannerPath]);

        return redirect()->route('admin.modules.index')
            ->with('success', 'Banner Modul #'.$module->module_number.' berhasil diperbarui.');
    }

    public function previewBannerSvg(Request $request, ModuleBannerService $bannerService): Response
    {
        $this->authorizeAdmin();

        $number = (int) $request->query('number', 1);
        $title = (string) $request->query('title', 'Judul Modul Edukasi');
        $subtitle = $request->query('subtitle');
        $theme = (string) $request->query('theme', 'teal');

        $svg = $bannerService->generateSvgString($number, $title, $subtitle, $theme);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    public function storeTopic(
        StoreModuleTopicRequest $request,
        int $moduleId,
        ModuleMaterialService $materialService,
    ): RedirectResponse {
        $module = EducationalModule::findOrFail($moduleId);
        $validated = $request->validated();

        $materialService->createTopic($module, $validated);

        return redirect()->route('admin.modules.index')
            ->with('success', 'Subbab '.$validated['topic_code'].' berhasil ditambahkan ke Modul '.$module->module_number.'.');
    }

    public function reorderTopics(
        ReorderModuleTopicsRequest $request,
        int $id,
        ModuleMaterialService $materialService,
    ): RedirectResponse {
        $module = EducationalModule::findOrFail($id);

        $materialService->reorderTopics($module, $request->validated('topic_ids'));

        return redirect()->route('admin.modules.index')
            ->with('success', 'Urutan subbab Modul '.$module->module_number.' berhasil diperbarui.');
    }

    public function updateTopic(
        UpdateModuleTopicRequest $request,
        int $id,
        ModuleMaterialService $materialService,
    ): RedirectResponse {
        $topic = $materialService->updateTopic(
            topicId: $id,
            validated: $request->validated(),
            isPartial: $request->isMethod('PATCH'),
        );

        return redirect()->route('admin.modules.index')
            ->with('success', 'Subbab '.$topic->topic_code.' ("'.$topic->title.'") berhasil diperbarui.');
    }

    public function saveTopicQuiz(
        StoreModuleTopicQuizRequest $request,
        int $topicId,
        ModuleTopicQuizService $quizService,
    ): RedirectResponse {
        $topic = ModuleTopic::findOrFail($topicId);
        $wasCreated = ! $topic->quiz()->exists();

        $quizService->saveQuiz($topic, $request->validated());

        return redirect()->route('admin.modules.index')
            ->with('success', $wasCreated ? 'Kuis materi berhasil dibuat.' : 'Kuis materi berhasil diperbarui.');
    }

    public function destroyTopicQuiz(int $topicId): RedirectResponse
    {
        $this->authorizeAdmin();

        $topic = ModuleTopic::findOrFail($topicId);
        $topic->quiz()->firstOrFail()->delete();

        return redirect()->route('admin.modules.index')
            ->with('success', 'Kuis materi berhasil dihapus.');
    }

    public function saveTopicVideo(
        StoreModuleTopicVideoRequest $request,
        int $topicId,
        ModuleTopicVideoService $videoService,
    ): RedirectResponse {
        $topic = ModuleTopic::findOrFail($topicId);
        $wasCreated = ! $topic->videos()->exists();

        $videoService->saveVideos($topic, $request->normalizedVideos());

        return redirect()->route('admin.modules.index')
            ->with('success', $wasCreated ? 'Video materi berhasil ditambahkan.' : 'Video materi berhasil diperbarui.');
    }

    public function destroyTopicVideo(int $topicId): RedirectResponse
    {
        $this->authorizeAdmin();

        $topic = ModuleTopic::findOrFail($topicId);
        $deleted = $topic->videos()->delete();
        abort_if($deleted === 0, 404);

        return redirect()->route('admin.modules.index')
            ->with('success', 'Video materi berhasil dihapus.');
    }

    public function destroyTopicVideoItem(
        int $topicId,
        int $videoId,
        ModuleTopicVideoService $videoService,
    ): RedirectResponse {
        $this->authorizeAdmin();

        $topic = ModuleTopic::findOrFail($topicId);
        $videoService->deleteVideo($topic, $videoId);

        return redirect()->route('admin.modules.index')
            ->with('success', 'Video materi berhasil dihapus.');
    }

    public function destroy(int $id, ModuleTopicPdfService $pdfService): RedirectResponse
    {
        $this->authorizeAdmin();

        $module = EducationalModule::with('topics:id,educational_module_id,pdf_path')->findOrFail($id);
        $moduleNumber = $module->module_number;
        $title = $module->title;
        $pdfPaths = $module->topics->pluck('pdf_path')->filter()->all();

        $module->delete();

        foreach ($pdfPaths as $path) {
            $pdfService->delete($path);
        }

        return redirect()->route('admin.modules.index')
            ->with('success', 'Modul #'.$moduleNumber.' ("'.$title.'") beserta seluruh subbabnya berhasil dihapus.');
    }

    public function destroyTopic(int $id, ModuleMaterialService $materialService): RedirectResponse
    {
        $this->authorizeAdmin();

        $topic = $materialService->deleteTopic($id);

        return redirect()->route('admin.modules.index')
            ->with('success', 'Subbab '.$topic->topic_code.' ("'.$topic->title.'") berhasil dihapus.');
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $this->authorizeAdmin();

        $filePath = public_path('templates/format_modul_sikera.xlsx');

        if (! file_exists($filePath)) {
            abort(404, 'File template format modul Excel belum ditemukan.');
        }

        return response()->download($filePath, 'Format_Modul_Edukasi_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(Request $request, ModuleExcelImportService $importService): RedirectResponse
    {
        $this->authorizeAdmin();

        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:15360'],
            'overwrite' => ['nullable'],
        ], [
            'excel_file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'excel_file.file' => 'Berkas yang diunggah tidak valid.',
            'excel_file.mimes' => 'File harus berformat Excel (.xlsx atau .xls).',
            'excel_file.max' => 'Ukuran file Excel maksimal 15 MB.',
        ]);

        try {
            $overwrite = $request->has('overwrite') ? (bool) $request->input('overwrite') : true;
            $result = $importService->import($request->file('excel_file')->getRealPath(), $overwrite);

            $msg = "Berhasil mengimpor file Excel. {$result['modules_created']} modul baru dibuat, {$result['modules_updated']} diperbarui, ".
                ($result['topics_created'] + $result['topics_updated']).' subbab, dan '.
                ($result['questions_created'] + $result['questions_updated']).' butir soal kuesioner berhasil disinkronkan.';

            return redirect()->route('admin.modules.index')->with('success', $msg);
        } catch (Throwable $e) {
            return redirect()->route('admin.modules.index')
                ->withErrors(['error' => 'Gagal mengimpor file Excel: '.$e->getMessage()]);
        }
    }
}
