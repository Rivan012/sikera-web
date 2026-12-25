<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EvaluationResponse;
use App\Models\TestQuestion;
use App\Services\EvaluationEligibilityService;
use App\Services\PostTestExcelExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminEvaluationApiController extends Controller
{
    public function index(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $typeFilter = (string) $request->query('type', 'all');
        $moduleFilter = (string) $request->query('module', 'all');
        $searchQuery = trim((string) $request->query('q', ''));
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $query = EvaluationResponse::with('user');

        if ($typeFilter !== '' && $typeFilter !== 'all') {
            $query->where('type', $typeFilter);
        }

        if ($moduleFilter !== '' && $moduleFilter !== 'all') {
            if ($moduleFilter === 'general') {
                $query->whereNull('module_number');
            } else {
                $query->where('module_number', (int) $moduleFilter);
            }
        }

        if ($searchQuery !== '') {
            $query->whereHas('user', function ($builder) use ($searchQuery): void {
                $builder->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('nim', 'like', "%{$searchQuery}%")
                    ->orWhere('initials', 'like', "%{$searchQuery}%")
                    ->orWhere('prodi', 'like', "%{$searchQuery}%");
            });
        }

        $paginator = $query->latest('submitted_at')->paginate($perPage);
        $userIds = $paginator->getCollection()->pluck('user_id')->filter()->unique()->all();
        $userSummaries = $eligibility->summarizeUsersEvaluations($userIds);

        $evaluations = $paginator->getCollection()->map(function (EvaluationResponse $eval) use ($userSummaries): array {
            $summary = $userSummaries[$eval->user_id] ?? null;
            $preScore = $eval->type === 'pre_test'
                ? (float) $eval->total_score
                : ($summary['avg_pre_score'] ?? null);
            $postScore = $eval->type === 'post_test'
                ? (int) $eval->total_score
                : ($summary['post_score'] ?? null);
            $pairedNGain = $eval->n_gain_score !== null
                ? (float) $eval->n_gain_score
                : ($summary['n_gain_score'] ?? null);

            return [
                'id' => $eval->id,
                'type' => $eval->type,
                'module_number' => $eval->module_number,
                'total_score' => $eval->total_score,
                'pre_score' => $preScore,
                'avg_pre_score' => $summary['avg_pre_score'] ?? null,
                'post_score' => $postScore,
                'n_gain_score' => $eval->n_gain_score,
                'paired_n_gain' => $pairedNGain,
                'submitted_at' => $eval->submitted_at?->toIso8601String(),
                'submitted_at_label' => $eval->submitted_at?->format('d M Y, H:i'),
                'user' => $eval->user ? [
                    'id' => $eval->user->id,
                    'name' => $eval->user->name,
                    'initials' => $eval->user->initials,
                    'nim' => $eval->user->nim,
                    'prodi' => $eval->user->prodi,
                    'fakultas' => $eval->user->fakultas,
                ] : null,
            ];
        })->values();

        $summaryRow = EvaluationResponse::query()
            ->selectRaw("
                COUNT(*) as total_evaluations,
                SUM(CASE WHEN type = 'post_test' THEN 1 ELSE 0 END) as total_posttests,
                SUM(CASE WHEN type = 'pre_test' THEN 1 ELSE 0 END) as total_pretests,
                AVG(CASE WHEN type = 'post_test' THEN total_score END) as avg_post_score,
                AVG(CASE WHEN type = 'pre_test' THEN total_score END) as avg_pre_score,
                AVG(CASE WHEN type = 'post_test' AND n_gain_score IS NOT NULL THEN n_gain_score END) as avg_n_gain,
                SUM(CASE WHEN type = 'post_test' AND n_gain_score >= 0.7 THEN 1 ELSE 0 END) as high_gain_count,
                SUM(CASE WHEN type = 'post_test' AND n_gain_score >= 0.3 AND n_gain_score < 0.7 THEN 1 ELSE 0 END) as medium_gain_count,
                SUM(CASE WHEN type = 'post_test' AND n_gain_score < 0.3 THEN 1 ELSE 0 END) as low_gain_count
            ")
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Daftar hasil evaluasi berhasil dimuat.',
            'data' => [
                'evaluations' => $evaluations,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'filters' => [
                    'type' => $typeFilter,
                    'module' => $moduleFilter,
                    'q' => $searchQuery !== '' ? $searchQuery : null,
                ],
                'summary' => [
                    'total_evaluations' => (int) ($summaryRow?->total_evaluations ?? 0),
                    'total_posttests' => (int) ($summaryRow?->total_posttests ?? 0),
                    'total_pretests' => (int) ($summaryRow?->total_pretests ?? 0),
                    'avg_post_score' => round((float) ($summaryRow?->avg_post_score ?? 0), 1),
                    'avg_pre_score' => round((float) ($summaryRow?->avg_pre_score ?? 0), 1),
                    'avg_n_gain' => round((float) ($summaryRow?->avg_n_gain ?? 0), 3),
                    'high_gain_count' => (int) ($summaryRow?->high_gain_count ?? 0),
                    'medium_gain_count' => (int) ($summaryRow?->medium_gain_count ?? 0),
                    'low_gain_count' => (int) ($summaryRow?->low_gain_count ?? 0),
                ],
            ],
        ]);
    }

    public function show(int $id, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $evaluation = EvaluationResponse::with('user')->find($id);

        if (! $evaluation) {
            return response()->json([
                'success' => false,
                'message' => 'Data evaluasi tidak ditemukan.',
            ], 404);
        }

        $user = $evaluation->user;
        $rawAnswers = $evaluation->raw_answers ?? [];
        $questionIds = ! empty($rawAnswers) ? array_keys($rawAnswers) : [];

        if (! empty($questionIds)) {
            $questions = TestQuestion::whereIn('id', $questionIds)->get()->keyBy('id');
        } elseif ($evaluation->module_number !== null) {
            $questions = TestQuestion::preTest()->where('module_target', $evaluation->module_number)->get()->keyBy('id');
        } else {
            $questions = TestQuestion::postTest()->get()->keyBy('id');
            if ($questions->isEmpty()) {
                $questions = TestQuestion::all()->keyBy('id');
            }
        }

        $comparisonScore = null;
        $comparisonRawAnswers = [];
        if ($evaluation->type === 'post_test' && $user) {
            $comparisonScore = $eligibility->calculateAggregatePretestScore($user);
        } elseif ($evaluation->type === 'pre_test') {
            $comparisonTest = EvaluationResponse::where('user_id', $evaluation->user_id)
                ->where('type', 'post_test')
                ->latest('submitted_at')
                ->first();
            $comparisonScore = $comparisonTest?->total_score;
            $comparisonRawAnswers = $comparisonTest?->raw_answers ?? [];
        }

        $questionItems = [];
        $correctCount = 0;
        $mcQuestionsCount = 0;
        $mcCorrectCount = 0;
        $likertQuestionsCount = 0;
        $likertEarnedPoints = 0;
        $likertMaxPoints = 0;
        $totalQuestions = count($questions);

        $number = 1;
        foreach ($questions as $qId => $question) {
            $userAns = isset($rawAnswers[$qId]) ? strtoupper(trim((string) $rawAnswers[$qId])) : null;
            $scored = $question->scoreAnswer($userAns);
            $isCorrect = $scored['is_full_score'];

            if ($isCorrect) {
                $correctCount++;
            }

            if ($question->isLikert()) {
                $likertQuestionsCount++;
                $likertEarnedPoints += $scored['earned_points'];
                $likertMaxPoints += $scored['max_points'];
            } else {
                $mcQuestionsCount++;
                if ($isCorrect) {
                    $mcCorrectCount++;
                }
            }

            $comparisonAns = isset($comparisonRawAnswers[$qId]) ? strtoupper((string) $comparisonRawAnswers[$qId]) : null;

            $questionItems[] = [
                'number' => $number++,
                'id' => $question->id,
                'answer_format' => $question->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                'module_target' => $question->module_target,
                'question_text' => $question->question_text,
                'options' => $question->options ?? [],
                'user_answer' => $userAns,
                'correct_answer' => $question->isLikert() ? null : strtoupper((string) $question->correct_answer),
                'is_correct' => $isCorrect,
                'earned_points' => $scored['earned_points'],
                'max_points' => $scored['max_points'],
                'explanation' => $question->explanation,
                'comparison_answer' => $comparisonAns,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail lembar jawaban evaluasi berhasil dimuat.',
            'data' => [
                'evaluation' => [
                    'id' => $evaluation->id,
                    'type' => $evaluation->type,
                    'module_number' => $evaluation->module_number,
                    'total_score' => $evaluation->total_score,
                    'n_gain_score' => $evaluation->n_gain_score,
                    'submitted_at' => $evaluation->submitted_at?->toIso8601String(),
                    'submitted_at_label' => $evaluation->submitted_at?->format('d M Y, H:i'),
                ],
                'student' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'initials' => $user->initials,
                    'nim' => $user->nim,
                    'email' => $user->email,
                    'prodi' => $user->prodi,
                    'fakultas' => $user->fakultas,
                ] : null,
                'question_items' => $questionItems,
                'correct_count' => $correctCount,
                'total_questions' => $totalQuestions,
                'mc_questions_count' => $mcQuestionsCount,
                'mc_correct_count' => $mcCorrectCount,
                'likert_questions_count' => $likertQuestionsCount,
                'likert_earned_points' => $likertEarnedPoints,
                'likert_max_points' => $likertMaxPoints,
                'comparison_score' => $comparisonScore,
            ],
        ]);
    }

    public function exportExcel(Request $request, PostTestExcelExportService $exportService): BinaryFileResponse
    {
        $filters = [
            'module' => $request->query('module'),
            'q' => $request->query('q'),
        ];

        $exported = $exportService->export($filters);

        return response()->download($exported['path'], $exported['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
