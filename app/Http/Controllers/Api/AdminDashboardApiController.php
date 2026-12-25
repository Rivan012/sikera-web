<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\PeriodLog;
use App\Models\TestQuestion;
use App\Models\User;
use App\Models\UserDailyActivity;
use App\Services\EvaluationEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardApiController extends Controller
{
    public function index(EvaluationEligibilityService $eligibility): JsonResponse
    {
        $totalMahasiswa = User::where('role', 'mahasiswa')->count();
        $pretestDone = User::where('role', 'mahasiswa')->where('pretest_completed', true)->count();
        $posttestDone = User::where('role', 'mahasiswa')->where('posttest_completed', true)->count();

        $participationRate = $totalMahasiswa > 0
            ? round(($pretestDone / $totalMahasiswa) * 100, 1)
            : 0.0;

        $avgNGain = round((float) (EvaluationResponse::where('type', 'post_test')
            ->whereNotNull('n_gain_score')
            ->avg('n_gain_score') ?: 0), 3);

        $nGainCategory = $eligibility->categorizeNGain($avgNGain);

        $avgPreScore = round((float) (EvaluationResponse::where('type', 'pre_test')->avg('total_score') ?: 0), 1);
        $avgPostScore = round((float) (EvaluationResponse::where('type', 'post_test')->avg('total_score') ?: 0), 1);

        $modules = EducationalModule::orderBy('module_number')->get();

        $preAvgByModule = EvaluationResponse::where('type', 'pre_test')
            ->whereNotNull('module_number')
            ->select('module_number', DB::raw('AVG(total_score) as avg_score'))
            ->groupBy('module_number')
            ->pluck('avg_score', 'module_number');

        $generalPreScores = EvaluationResponse::where('type', 'pre_test')
            ->whereNull('module_number')
            ->pluck('scores_per_module');

        $scoresByModule = [];
        foreach ($modules as $mod) {
            $preAvg = $preAvgByModule->get($mod->module_number);

            if ($preAvg === null) {
                $key = 'Modul '.$mod->module_number;
                $preAvg = $generalPreScores
                    ->map(fn ($scores) => is_array($scores) && isset($scores[$key]) ? $scores[$key] : null)
                    ->filter(fn ($value) => $value !== null)
                    ->avg();
            }

            $scoresByModule[] = [
                'modul' => 'Modul '.$mod->module_number,
                'pre' => round((float) ($preAvg ?? $avgPreScore), 1),
                'post' => $avgPostScore,
            ];
        }

        $fakultasStats = User::where('role', 'mahasiswa')
            ->where('pretest_completed', true)
            ->select('fakultas', DB::raw('count(*) as total'))
            ->groupBy('fakultas')
            ->get()
            ->map(fn ($row): array => [
                'fakultas' => $row->fakultas,
                'total' => (int) $row->total,
            ])
            ->values();

        $recentModels = EvaluationResponse::with('user')
            ->latest('submitted_at')
            ->take(10)
            ->get();

        $recentUserSummaries = $eligibility->summarizeUsersEvaluations(
            $recentModels->pluck('user_id')->filter()->unique()->all()
        );

        $recentEvaluations = $recentModels->map(function (EvaluationResponse $ev) use ($recentUserSummaries): array {
            $summary = $recentUserSummaries[$ev->user_id] ?? null;
            $preScore = $ev->type === 'pre_test'
                ? (float) $ev->total_score
                : ($summary['avg_pre_score'] ?? null);
            $postScore = $ev->type === 'post_test'
                ? (int) $ev->total_score
                : ($summary['post_score'] ?? null);
            $pairedNGain = $ev->n_gain_score !== null
                ? (float) $ev->n_gain_score
                : ($summary['n_gain_score'] ?? null);

            return [
                'id' => $ev->id,
                'type' => $ev->type,
                'module_number' => $ev->module_number,
                'total_score' => $ev->total_score,
                'pre_score' => $preScore,
                'post_score' => $postScore,
                'n_gain_score' => $ev->n_gain_score,
                'paired_n_gain' => $pairedNGain,
                'submitted_at' => $ev->submitted_at?->toIso8601String(),
                'submitted_at_label' => $ev->submitted_at?->format('d M Y, H:i'),
                'user_name' => $ev->user?->name ?? 'Mahasiswa',
                'user_nim' => $ev->user?->nim ?? '-',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Data ringkasan dashboard admin berhasil dimuat.',
            'data' => [
                'total_mahasiswa' => $totalMahasiswa,
                'pretest_done' => $pretestDone,
                'posttest_done' => $posttestDone,
                'participation_rate' => $participationRate,
                'avg_n_gain' => $avgNGain,
                'n_gain_category' => $nGainCategory,
                'avg_pre_score' => $avgPreScore,
                'avg_post_score' => $avgPostScore,
                'scores_by_module' => $scoresByModule,
                'fakultas_stats' => $fakultasStats,
                'recent_evaluations' => $recentEvaluations,
                'total_pretest_questions' => TestQuestion::preTest()->count(),
                'total_posttest_questions' => TestQuestion::postTest()->count(),
                'total_period_logs' => PeriodLog::count(),
                'total_daily_activities' => UserDailyActivity::count(),
            ],
        ]);
    }
}
