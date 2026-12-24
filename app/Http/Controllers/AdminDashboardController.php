<?php

namespace App\Http\Controllers;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\PeriodLog;
use App\Models\TestQuestion;
use App\Models\User;
use App\Models\UserDailyActivity;
use App\Services\EvaluationEligibilityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function index(EvaluationEligibilityService $eligibility): Response
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403);
        }

        $totalMahasiswa = User::where('role', 'mahasiswa')->count();
        $pretestDone = User::where('role', 'mahasiswa')->where('pretest_completed', true)->count();
        $posttestDone = User::where('role', 'mahasiswa')->where('posttest_completed', true)->count();

        $participationRate = $totalMahasiswa > 0
            ? round(($pretestDone / $totalMahasiswa) * 100, 1)
            : 0;

        $avgNGain = round((float) (EvaluationResponse::where('type', 'post_test')
            ->whereNotNull('n_gain_score')
            ->avg('n_gain_score') ?: 0), 3);

        $nGainCategory = $avgNGain >= 0.7 ? 'Tinggi' : ($avgNGain >= 0.3 ? 'Sedang' : 'Rendah');

        $avgPreScore = round((float) (EvaluationResponse::where('type', 'pre_test')->avg('total_score') ?: 0), 1);
        $avgPostScore = round((float) (EvaluationResponse::where('type', 'post_test')->avg('total_score') ?: 0), 1);

        $modules = EducationalModule::orderBy('module_number')->get();
        $scoresByModule = [];
        foreach ($modules as $mod) {
            $preAvg = EvaluationResponse::where('type', 'pre_test')
                ->where('module_number', $mod->module_number)
                ->avg('total_score');

            if ($preAvg === null) {
                $key = 'Modul '.$mod->module_number;
                $preAvg = EvaluationResponse::where('type', 'pre_test')
                    ->whereNull('module_number')
                    ->get()
                    ->pluck('scores_per_module')
                    ->map(fn ($s) => is_array($s) && isset($s[$key]) ? $s[$key] : null)
                    ->filter(fn ($v) => $v !== null)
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
            ->get();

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
                'submitted_at' => $ev->submitted_at?->format('d M Y, H:i'),
                'user_name' => $ev->user?->name ?? 'Mahasiswa',
                'user_nim' => $ev->user?->nim ?? '-',
            ];
        });

        return Inertia::render('Admin/Dashboard', [
            'totalMahasiswa' => $totalMahasiswa,
            'pretestDone' => $pretestDone,
            'posttestDone' => $posttestDone,
            'participationRate' => $participationRate,
            'avgNGain' => $avgNGain,
            'nGainCategory' => $nGainCategory,
            'avgPreScore' => $avgPreScore,
            'avgPostScore' => $avgPostScore,
            'scoresByModule' => $scoresByModule,
            'fakultasStats' => $fakultasStats,
            'recentEvaluations' => $recentEvaluations,
            'totalPretestQuestions' => TestQuestion::preTest()->count(),
            'totalPosttestQuestions' => TestQuestion::postTest()->count(),
            'totalPeriodLogs' => PeriodLog::count(),
            'totalDailyActivities' => UserDailyActivity::count(),
        ]);
    }
}
