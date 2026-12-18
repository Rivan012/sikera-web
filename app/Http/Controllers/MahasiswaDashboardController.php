<?php

namespace App\Http\Controllers;

use App\Models\BmiLog;
use App\Models\EducationalModule;
use App\Models\ModuleProgress;
use App\Models\PeriodLog;
use App\Services\EvaluationEligibilityService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class MahasiswaDashboardController extends Controller
{
    public function index(EvaluationEligibilityService $eligibility): Response
    {
        $user = Auth::user();
        $modules = EducationalModule::with(['topics:id,educational_module_id'])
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

        $moduleItems = $modules->map(function (EducationalModule $m) use ($completedTopicIds, $eligibility, $preSummary): array {
            $doneCount = $m->topics->filter(fn ($t): bool => $completedTopicIds->has($t->id))->count();
            $pretestScore = $eligibility->resolveModulePretestScore($preSummary, $m->module_number);

            return [
                'id' => $m->id,
                'module_number' => $m->module_number,
                'title' => $m->title,
                'estimated_time' => $m->estimated_time,
                'topics_count' => $m->topics_count,
                'completed_topics' => $doneCount,
                'has_pretest' => $pretestScore !== null,
                'pretest_score' => $pretestScore,
            ];
        });

        $latestPeriod = PeriodLog::where('user_id', $user->id)->latest()->first();
        $latestBmi = BmiLog::where('user_id', $user->id)->latest()->first();

        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $avgPreScore = $preSummary['avg_score'] ?? 0.0;

        return Inertia::render('Mahasiswa/Dashboard', [
            'modules' => $moduleItems,
            'latestPeriod' => $latestPeriod ? [
                'start_date' => $latestPeriod->start_date->format('d M Y'),
                'cycle_length' => $latestPeriod->cycle_length,
                'flow_level' => $latestPeriod->flow_level,
                'nrs_pain_score' => $latestPeriod->nrs_pain_score,
            ] : null,
            'latestBmi' => $latestBmi ? [
                'bmi_value' => $latestBmi->bmi_value,
                'category' => $latestBmi->category,
                'advice' => $latestBmi->advice,
            ] : null,
            'avgPreScore' => $avgPreScore,
            'hasAnyPretest' => $preSummary['completed_count'] > 0,
            'posttestGate' => $posttestGate,
        ]);
    }
}
