<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModuleTopicQuizAttemptRequest;
use App\Models\EducationalModule;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Services\EvaluationEligibilityService;
use App\Services\ModuleTopicPdfService;
use App\Services\ModuleTopicQuizService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EducationalModuleController extends Controller
{
    /**
     * @param  array{is_locked: bool, lock_reason: string|null, required_module_id: int|null, required_module_number: int|null}  $access
     */
    private function redirectIfLocked(EducationalModule $module, array $access): ?RedirectResponse
    {
        if (! $access['is_locked']) {
            return null;
        }

        if ($access['lock_reason'] === 'pretest_required') {
            return redirect()->route('pretest.show')
                ->with('warning', 'Materi terkunci. Selesaikan Pre-Test awal terlebih dahulu untuk membuka Modul 1.');
        }

        $targetRoute = $access['required_module_id']
            ? route('modules.show', $access['required_module_id'])
            : route('modules.index');

        return redirect($targetRoute)
            ->with('warning', 'Modul '.$module->module_number.' masih terkunci. Selesaikan seluruh subbab pada Modul '.$access['required_module_number'].' terlebih dahulu.');
    }

    public function index(EvaluationEligibilityService $eligibility): Response
    {
        $user = Auth::user();
        $modules = EducationalModule::with(['topics:id,educational_module_id,pdf_path'])
            ->withCount('topics')
            ->orderBy('module_number')
            ->get();

        $allTopicIds = $modules->flatMap(fn (EducationalModule $m) => $m->topics->pluck('id'));
        $completedTopicIds = $allTopicIds->isEmpty()
            ? collect()
            : ModuleProgress::where('user_id', $user->id)
                ->whereIn('module_topic_id', $allTopicIds)
                ->where('is_completed', true)
                ->pluck('module_topic_id')
                ->flip();

        $preStatus = $eligibility->getPretestStatus($user);
        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $accessMap = $eligibility->getModuleAccessMap($user, $modules, $completedTopicIds);

        $moduleItems = [];
        foreach ($modules as $module) {
            $access = $accessMap[$module->id];
            $completedCount = $access['completed_topics'];
            $pdfCount = $module->topics->filter(
                fn (ModuleTopic $topic): bool => $topic->hasPdf()
            )->count();

            $percentage = $module->topics_count > 0 ? (int) round(($completedCount / $module->topics_count) * 100) : 0;

            $moduleItems[] = [
                'id' => $module->id,
                'module_number' => $module->module_number,
                'title' => $module->title,
                'subtitle' => $module->subtitle,
                'description' => $module->description,
                'banner_image' => $module->banner_image ?: '/images/banners/banner-module-'.(($module->module_number % 4) ?: 4).'.svg',
                'estimated_time' => $module->estimated_time,
                'completed' => $completedCount,
                'total' => $module->topics_count,
                'pdf_count' => $pdfCount,
                'percentage' => $percentage,
                'has_pretest' => $preStatus['has_completed_pretest'],
                'is_locked' => $access['is_locked'],
                'lock_reason' => $access['lock_reason'],
                'required_module_id' => $access['required_module_id'],
                'required_module_number' => $access['required_module_number'],
                'required_module_title' => $access['required_module_title'],
                'all_topics_done' => $access['is_completed'],
            ];
        }

        return Inertia::render('Modules/Index', [
            'modules' => $moduleItems,
            'pretestStatus' => $preStatus,
            'avgPreScore' => $preStatus['score'],
            'posttestGate' => $posttestGate,
        ]);
    }

    public function show(int $id, EvaluationEligibilityService $eligibility): Response|RedirectResponse
    {
        $user = Auth::user();
        $module = EducationalModule::with([
            'topics' => fn ($q) => $q->orderBy('order_index')->withCount('videos'),
        ])->findOrFail($id);
        $access = $eligibility->getModuleAccess($user, $module);

        if ($user->isMahasiswa() && ($redirect = $this->redirectIfLocked($module, $access))) {
            return $redirect;
        }

        $completedTopicIds = ModuleProgress::where('user_id', $user->id)
            ->whereIn('module_topic_id', $module->topics->pluck('id'))
            ->where('is_completed', true)
            ->pluck('module_topic_id')
            ->toArray();

        $allTopicsDone = count($completedTopicIds) >= $module->topics->count() && $module->topics->count() > 0;

        $topics = $module->topics->map(fn (ModuleTopic $topic): array => [
            'id' => $topic->id,
            'topic_code' => $topic->topic_code,
            'title' => $topic->title,
            'order_index' => $topic->order_index,
            'has_pdf' => $topic->hasPdf(),
            'pdf_size_label' => $topic->formattedPdfSize(),
            'has_video' => $topic->hasPdf() && $topic->videos_count > 0,
            'video_count' => $topic->hasPdf() ? $topic->videos_count : 0,
            'is_completed' => in_array($topic->id, $completedTopicIds, true),
        ]);

        $preStatus = $eligibility->getPretestStatus($user);
        $posttestGate = $eligibility->syncAllModulesCompletion($user);

        return Inertia::render('Modules/Show', [
            'module' => [
                'id' => $module->id,
                'module_number' => $module->module_number,
                'title' => $module->title,
                'subtitle' => $module->subtitle,
                'description' => $module->description,
                'banner_image' => $module->banner_image ?: '/images/banners/banner-module-'.(($module->module_number % 4) ?: 4).'.svg',
                'estimated_time' => $module->estimated_time,
                'topics_count' => $module->topics->count(),
                'pdf_count' => $module->topics->filter(fn (ModuleTopic $t): bool => $t->hasPdf())->count(),
            ],
            'topics' => $topics,
            'allTopicsDone' => $allTopicsDone,
            'nextModule' => $access['next_module_id'] ? [
                'id' => $access['next_module_id'],
                'module_number' => $access['next_module_number'],
                'title' => $access['next_module_title'],
            ] : null,
            'posttestGate' => $posttestGate,
            'evaluationSummary' => [
                'pretest_score' => $preStatus['score'],
                'pretest_submitted_at' => $preStatus['submitted_at_label'],
                'posttest_score' => $posttestGate['latest_posttest']['total_score'] ?? null,
                'n_gain_score' => $posttestGate['latest_posttest']['n_gain_score'] ?? null,
                'effectiveness_category' => $posttestGate['latest_posttest']['effectiveness_category'] ?? null,
            ],
        ]);
    }

    public function showTopic(
        int $moduleId,
        int $topicId,
        ModuleTopicPdfService $pdfService,
        EvaluationEligibilityService $eligibility
    ): Response|RedirectResponse {
        $user = Auth::user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);
        $access = $eligibility->getModuleAccess($user, $module);

        if ($user->isMahasiswa() && ($redirect = $this->redirectIfLocked($module, $access))) {
            return $redirect;
        }

        $progress = ModuleProgress::firstOrCreate(
            ['user_id' => $user->id, 'module_topic_id' => $topic->id],
            ['is_completed' => false]
        );

        if (! $progress->is_completed) {
            $progress->update(['is_completed' => true, 'completed_at' => now()]);
            $user->increment('points', 10);
        }

        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $updatedAccess = $eligibility->getModuleAccess($user, $module);

        $allTopics = ModuleTopic::where('educational_module_id', $moduleId)->orderBy('order_index')->get();
        $currentIndex = $allTopics->search(fn (ModuleTopic $t): bool => $t->id === $topic->id);
        $prevTopic = $currentIndex > 0 ? $allTopics[$currentIndex - 1] : null;
        $nextTopic = $currentIndex < $allTopics->count() - 1 ? $allTopics[$currentIndex + 1] : null;

        $hasPdfFile = $pdfService->exists($topic->pdf_path);
        $pdfUrl = $hasPdfFile ? route('modules.topic.pdf', [$module->id, $topic->id]) : null;
        $quiz = $hasPdfFile ? $topic->quiz()->with('questions')->first() : null;
        $videos = $hasPdfFile ? $topic->videos()->get() : collect();
        $firstVideo = $videos->first();
        $latestQuizAttempt = $quiz?->attempts()
            ->where('user_id', $user->id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->first();

        return Inertia::render('Modules/Topic', [
            'module' => [
                'id' => $module->id,
                'module_number' => $module->module_number,
                'title' => $module->title,
            ],
            'topic' => [
                'id' => $topic->id,
                'topic_code' => $topic->topic_code,
                'title' => $topic->title,
                'pdf_original_name' => $topic->pdf_original_name,
                'pdf_size_label' => $topic->formattedPdfSize(),
                'pdf_version' => (string) ($topic->updated_at?->timestamp ?? $topic->pdf_size ?? 1),
                'content_html' => $topic->content_html,
            ],
            'allTopics' => $allTopics->map(fn (ModuleTopic $item): array => [
                'id' => $item->id,
                'topic_code' => $item->topic_code,
                'title' => $item->title,
            ]),
            'prevTopic' => $prevTopic ? [
                'id' => $prevTopic->id,
                'topic_code' => $prevTopic->topic_code,
                'title' => $prevTopic->title,
            ] : null,
            'nextTopic' => $nextTopic ? [
                'id' => $nextTopic->id,
                'topic_code' => $nextTopic->topic_code,
                'title' => $nextTopic->title,
            ] : null,
            'nextModule' => ($updatedAccess['is_completed'] && $updatedAccess['next_module_id']) ? [
                'id' => $updatedAccess['next_module_id'],
                'module_number' => $updatedAccess['next_module_number'],
                'title' => $updatedAccess['next_module_title'],
            ] : null,
            'hasPdfFile' => $hasPdfFile,
            'pdfUrl' => $pdfUrl,
            'video' => $firstVideo ? [
                'id' => $firstVideo->id,
                'position' => $firstVideo->position,
                'youtube_video_id' => $firstVideo->youtube_video_id,
                'description' => $firstVideo->description,
                'order_index' => $firstVideo->order_index,
            ] : null,
            'videos' => $videos->map(fn (ModuleTopicVideo $item): array => [
                'id' => $item->id,
                'position' => $item->position,
                'youtube_video_id' => $item->youtube_video_id,
                'description' => $item->description,
                'order_index' => $item->order_index,
            ])->values(),
            'quiz' => $quiz ? [
                'position' => $quiz->position,
                'questions' => $quiz->questions->map(fn ($question): array => [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'options' => $question->options,
                ])->values(),
            ] : null,
            'latestQuizAttempt' => $latestQuizAttempt ? [
                'score' => $latestQuizAttempt->score,
                'correct_answers' => $latestQuizAttempt->correct_answers,
                'total_questions' => $latestQuizAttempt->total_questions,
            ] : null,
            'quizResult' => session()->get('topic_quiz_result'),
            'posttestGate' => $posttestGate,
        ]);
    }

    public function submitTopicQuiz(
        StoreModuleTopicQuizAttemptRequest $request,
        int $moduleId,
        int $topicId,
        ModuleTopicPdfService $pdfService,
        ModuleTopicQuizService $quizService,
        EvaluationEligibilityService $eligibility,
    ): RedirectResponse {
        $user = $request->user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);
        $access = $eligibility->getModuleAccess($user, $module);

        if ($user->isMahasiswa() && ($redirect = $this->redirectIfLocked($module, $access))) {
            return $redirect;
        }

        abort_unless($pdfService->exists($topic->pdf_path), 404, 'Kuis hanya tersedia untuk materi PDF.');

        $quiz = $topic->quiz()->with('questions')->firstOrFail();
        $result = $quizService->submitAttempt($quiz, $user, $request->validated('answers'));

        return redirect()->route('modules.topic', [$module->id, $topic->id])
            ->with('topic_quiz_result', [
                'correct_answers' => $result['attempt']->correct_answers,
                'total_questions' => $result['attempt']->total_questions,
                'score' => $result['attempt']->score,
                'results' => $result['results'],
            ]);
    }

    public function streamTopicPdf(
        Request $request,
        int $moduleId,
        int $topicId,
        ModuleTopicPdfService $pdfService,
        EvaluationEligibilityService $eligibility,
    ): BinaryFileResponse|RedirectResponse {
        $user = Auth::user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);
        $access = $eligibility->getModuleAccess($user, $module);

        if ($user->isMahasiswa() && $access['is_locked']) {
            $message = $access['lock_reason'] === 'pretest_required'
                ? 'Selesaikan Pre-Test awal terlebih dahulu untuk membuka berkas PDF materi.'
                : 'Modul '.$module->module_number.' masih terkunci. Selesaikan seluruh subbab pada Modul '.$access['required_module_number'].' terlebih dahulu.';

            if ($request->expectsJson() || $request->ajax()) {
                abort(403, $message);
            }

            return $this->redirectIfLocked($module, $access);
        }

        return $pdfService->streamResponse($topic);
    }
}
