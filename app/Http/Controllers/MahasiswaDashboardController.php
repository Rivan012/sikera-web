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
        $completedTopicIds = $allTopicIds->isEmpty()
            ? collect()
            : ModuleProgress::where('user_id', $user->id)
                ->whereIn('module_topic_id', $allTopicIds)
                ->where('is_completed', true)
                ->pluck('module_topic_id')
                ->flip();

        $preStatus = $eligibility->getPretestStatus($user);
        $accessMap = $eligibility->getModuleAccessMap($user, $modules, $completedTopicIds);

        $moduleItems = $modules->map(function (EducationalModule $m) use ($preStatus, $accessMap): array {
            $access = $accessMap[$m->id];

            return [
                'id' => $m->id,
                'module_number' => $m->module_number,
                'title' => $m->title,
                'estimated_time' => $m->estimated_time,
                'topics_count' => $m->topics_count,
                'completed_topics' => $access['completed_topics'],
                'has_pretest' => $preStatus['has_completed_pretest'],
                'is_locked' => $access['is_locked'],
                'lock_reason' => $access['lock_reason'],
                'required_module_id' => $access['required_module_id'],
                'required_module_number' => $access['required_module_number'],
            ];
        });

        $latestPeriod = PeriodLog::where('user_id', $user->id)->latest()->first();
        $latestBmi = BmiLog::where('user_id', $user->id)->latest()->first();

        $posttestGate = $eligibility->syncAllModulesCompletion($user);
        $avgPreScore = $preStatus['score'] ?? 0.0;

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
            'hasAnyPretest' => $preStatus['has_submitted_pretest'],
            'pretestStatus' => $preStatus,
            'posttestGate' => $posttestGate,
        ]);
    }
}
