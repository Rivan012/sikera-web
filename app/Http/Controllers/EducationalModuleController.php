<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModuleTopicQuizAttemptRequest;
use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\User;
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
    private function hasCompletedPretest(User $user, EducationalModule $module): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->where(function ($q) use ($module): void {
                $q->where('module_number', $module->module_number)
                    ->orWhereNull('module_number');
            })
            ->exists();
    }

    public function index(EvaluationEligibilityService $eligibility): Response
    {
        $user = Auth::user();
        $modules = EducationalModule::with(['topics:id,educational_module_id,pdf_path'])
            ->withCount('topics')
            ->orderBy('module_number')
            ->get();

        $allTopicIds = $modules->flatMap(fn (EducationalModule $m) => $m->topics->pluck('id'));
        $completedTopicIds = ModuleProgress::where('user_id', $user->id)
            ->whereIn('module_topic_id', $allTopicIds)
            ->where('is_completed', true)
            ->pluck('module_topic_id')
            ->flip();

        $preSummary = $eligibility->getPretestScoresByModule($user);
        $posttestGate = $eligibility->syncAllModulesCompletion($user);

        $moduleItems = [];
        foreach ($modules as $module) {
            $completedCount = $module->topics->filter(
                fn (ModuleTopic $topic): bool => $completedTopicIds->has($topic->id)
            )->count();

            $pdfCount = $module->topics->filter(
                fn (ModuleTopic $topic): bool => $topic->hasPdf()
            )->count();

            $pretestScore = $eligibility->resolveModulePretestScore($preSummary, $module->module_number);
            $hasPretest = $user->isAdmin() || $pretestScore !== null;
            $percentage = $module->topics_count > 0 ? (int) round(($completedCount / $module->topics_count) * 100) : 0;
            $allTopicsDone = ($completedCount >= $module->topics_count) && $module->topics_count > 0;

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
                'has_pretest' => $hasPretest,
                'pretest_score' => $pretestScore,
                'all_topics_done' => $allTopicsDone,
            ];
        }

        return Inertia::render('Modules/Index', [
            'modules' => $moduleItems,
            'avgPreScore' => $preSummary['avg_score'],
            'completedPretestCount' => $preSummary['completed_count'],
            'posttestGate' => $posttestGate,
        ]);
    }

    public function show(int $id, EvaluationEligibilityService $eligibility): Response|RedirectResponse
    {
        $user = Auth::user();
        $module = EducationalModule::with(['topics' => fn ($q) => $q->orderBy('order_index')])->findOrFail($id);

        if ($user->isMahasiswa() && ! $this->hasCompletedPretest($user, $module)) {
            return redirect()->route('modules.pretest.show', $module->id)
                ->with('warning', 'Materi Modul '.$module->module_number.' terkunci. Kerjakan Pre-Test Modul '.$module->module_number.' terlebih dahulu.');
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
            'has_pdf' => $topic->hasPdf(),
            'pdf_size_label' => $topic->formattedPdfSize(),
            'has_video' => filled($topic->youtube_video_id),
            'material_description' => $topic->material_description,
            'is_completed' => in_array($topic->id, $completedTopicIds, true),
        ]);

        $preSummary = $eligibility->getPretestScoresByModule($user);
        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $modulePreEntry = $preSummary['by_module'][$module->module_number] ?? null;
        $modulePreScore = $eligibility->resolveModulePretestScore($preSummary, $module->module_number);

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
            'posttestGate' => $posttestGate,
            'evaluationSummary' => [
                'module_pretest_score' => $modulePreScore,
                'module_pretest_submitted_at' => $modulePreEntry['submitted_at'] ?? null,
                'avg_pretest_score' => $preSummary['avg_score'],
                'completed_pretest_count' => $preSummary['completed_count'],
                'posttest_score' => $posttestGate['latest_posttest']['total_score'] ?? null,
                'n_gain_score' => $posttestGate['latest_posttest']['n_gain_score'] ?? null,
                'effectiveness_category' => $posttestGate['latest_posttest']['effectiveness_category'] ?? null,
            ],
            'justSubmittedPretest' => session()->get('pretest_result'),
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

        if ($user->isMahasiswa() && ! $this->hasCompletedPretest($user, $module)) {
            return redirect()->route('modules.pretest.show', $module->id)
                ->with('warning', 'Selesaikan Pre-Test Modul '.$module->module_number.' terlebih dahulu untuk membaca subbab.');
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

        $allTopics = ModuleTopic::where('educational_module_id', $moduleId)->orderBy('order_index')->get();
        $currentIndex = $allTopics->search(fn (ModuleTopic $t): bool => $t->id === $topic->id);
        $prevTopic = $currentIndex > 0 ? $allTopics[$currentIndex - 1] : null;
        $nextTopic = $currentIndex < $allTopics->count() - 1 ? $allTopics[$currentIndex + 1] : null;

        $hasPdfFile = $pdfService->exists($topic->pdf_path);
        $pdfUrl = $hasPdfFile ? route('modules.topic.pdf', [$module->id, $topic->id]) : null;
        $quiz = $hasPdfFile ? $topic->quiz()->with('questions')->first() : null;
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
                'youtube_video_id' => $topic->youtube_video_id,
                'material_description' => $topic->material_description,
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
            'hasPdfFile' => $hasPdfFile,
            'pdfUrl' => $pdfUrl,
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
    ): RedirectResponse {
        $user = $request->user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);

        if ($user->isMahasiswa() && ! $this->hasCompletedPretest($user, $module)) {
            return redirect()->route('modules.pretest.show', $module->id)
                ->with('warning', 'Selesaikan Pre-Test Modul '.$module->module_number.' terlebih dahulu untuk mengerjakan kuis.');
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
        ModuleTopicPdfService $pdfService
    ): BinaryFileResponse|RedirectResponse {
        $user = Auth::user();
        $module = EducationalModule::findOrFail($moduleId);
        $topic = ModuleTopic::where('educational_module_id', $moduleId)->findOrFail($topicId);

        if ($user->isMahasiswa() && ! $this->hasCompletedPretest($user, $module)) {
            if ($request->expectsJson() || $request->ajax()) {
                abort(403, 'Selesaikan Pre-Test Modul '.$module->module_number.' terlebih dahulu.');
            }

            return redirect()->route('modules.pretest.show', $module->id)
                ->with('warning', 'Selesaikan Pre-Test Modul '.$module->module_number.' terlebih dahulu untuk membuka berkas PDF materi.');
        }

        return $pdfService->streamResponse($topic);
    }
}
