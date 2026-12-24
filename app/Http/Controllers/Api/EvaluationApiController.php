<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EvaluationResponse;
use App\Models\TestQuestion;
use App\Models\User;
use App\Services\EvaluationEligibilityService;
use App\Services\GoogleSheetsSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EvaluationApiController extends Controller
{
    public function pretestStatus(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $pretestStatus = $eligibility->getPretestStatus($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Status Pre-Test berhasil dimuat.',
            'data' => [
                'pretest_status' => $pretestStatus,
            ],
        ]);
    }

    public function getPretestQuestions(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $pretestStatus = $eligibility->getPretestStatus($user);

        if ($user->isMahasiswa() && $pretestStatus['has_submitted_pretest']) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Pre-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'pretest_status' => $pretestStatus,
                ],
            ], 403);
        }

        $questions = TestQuestion::preTest()->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'Soal Pre-Test berhasil dimuat.',
            'data' => [
                'total_questions' => $questions->count(),
                'questions' => $questions->map(fn (TestQuestion $q): array => [
                    'id' => $q->id,
                    'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                    'question_text' => $q->question_text,
                    'options' => $q->publicOptions(),
                ]),
                'pretest_status' => $pretestStatus,
            ],
        ]);
    }

    public function submitPretest(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $pretestStatus = $eligibility->getPretestStatus($user);

        if ($user->isMahasiswa() && $pretestStatus['has_submitted_pretest']) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Pre-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'pretest_status' => $pretestStatus,
                ],
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'answers' => ['required', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Format jawaban tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $questions = TestQuestion::preTest()->orderBy('id')->get();
        $answers = $request->input('answers');
        $rawAnswers = [];
        $totalRatio = 0.0;
        $correctCount = 0;

        foreach ($questions as $q) {
            $rawVal = $answers[$q->id] ?? null;
            $userAns = is_scalar($rawVal) ? strtoupper(trim((string) $rawVal)) : null;
            if ($userAns !== null && $userAns !== '') {
                $rawAnswers[$q->id] = $userAns;
            }

            $scored = $q->scoreAnswer($userAns);
            $totalRatio += $scored['ratio'];
            if ($scored['is_full_score']) {
                $correctCount++;
            }
        }

        $totalScore = $questions->isNotEmpty()
            ? (int) round(($totalRatio / $questions->count()) * 100)
            : 0;

        $pretest = DB::transaction(function () use ($user, $rawAnswers, $answers, $totalScore): ?EvaluationResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isMahasiswa() && (
                (bool) $lockedUser->pretest_completed
                || EvaluationResponse::where('user_id', $lockedUser->id)->where('type', 'pre_test')->exists()
            )) {
                return null;
            }

            $created = EvaluationResponse::create([
                'user_id' => $lockedUser->id,
                'type' => 'pre_test',
                'module_number' => null,
                'raw_answers' => $rawAnswers !== [] ? $rawAnswers : $answers,
                'scores_per_module' => null,
                'total_score' => $totalScore,
                'submitted_at' => now(),
            ]);

            $lockedUser->update([
                'pretest_completed' => true,
                'points' => (int) $lockedUser->points + 25,
            ]);

            return $created;
        });

        if ($pretest === null) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Pre-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'pretest_status' => $eligibility->getPretestStatus($user->fresh()),
                ],
            ], 403);
        }

        GoogleSheetsSyncService::syncPretestSubmission($user->fresh(), $pretest);

        return response()->json([
            'success' => true,
            'message' => 'Pre-Test selesai! Modul 1 kini telah dibuka.',
            'data' => [
                'total_questions' => $questions->count(),
                'correct_answers' => $correctCount,
                'score' => $totalScore,
                'points_earned' => 25,
                'pretest_status' => $eligibility->getPretestStatus($user->fresh()),
            ],
        ]);
    }

    public function status(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $gate = $eligibility->syncAllModulesCompletion($user);

        return response()->json([
            'success' => true,
            'message' => 'Status kelayakan Post-Test berhasil dimuat.',
            'data' => [
                'pretest_average_score' => $eligibility->calculateAggregatePretestScore($user),
                'posttest_gate' => $gate,
            ],
        ]);
    }

    public function getQuestions(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $gate = $eligibility->syncAllModulesCompletion($user);

        if ($user->isMahasiswa() && $gate['has_completed_posttest']) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Post-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'posttest_gate' => $gate,
                ],
            ], 403);
        }

        if ($user->isMahasiswa() && ! $gate['is_posttest_unlocked']) {
            $reason = $gate['all_modules_completed'] ? 'waiting_period' : 'modules_incomplete';
            $message = $gate['all_modules_completed']
                ? 'Post-Test baru dapat dibuka 3 hari setelah seluruh modul selesai dipelajari.'
                : 'Selesaikan seluruh modul pembelajaran terlebih dahulu sebelum mengakses Post-Test.';

            return response()->json([
                'success' => false,
                'reason' => $reason,
                'message' => $message,
                'data' => [
                    'posttest_gate' => $gate,
                ],
            ], 403);
        }

        $questions = TestQuestion::postTest()->orderBy('id')->get();
        if ($questions->isEmpty()) {
            $questions = TestQuestion::orderBy('id')->get();
        }

        return response()->json([
            'success' => true,
            'message' => 'Soal Post-Test berhasil dimuat.',
            'data' => [
                'pretest_average_score' => $eligibility->calculateAggregatePretestScore($user),
                'total_questions' => $questions->count(),
                'questions' => $questions->map(fn (TestQuestion $q): array => [
                    'id' => $q->id,
                    'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                    'question_text' => $q->question_text,
                    'options' => $q->publicOptions(),
                ]),
                'posttest_gate' => $gate,
            ],
        ]);
    }

    public function submit(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $user = $request->user();
        $gate = $eligibility->syncAllModulesCompletion($user);

        if ($user->isMahasiswa() && $gate['has_completed_posttest']) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Post-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'posttest_gate' => $gate,
                ],
            ], 403);
        }

        if ($user->isMahasiswa() && ! $gate['is_posttest_unlocked']) {
            $reason = $gate['all_modules_completed'] ? 'waiting_period' : 'modules_incomplete';

            return response()->json([
                'success' => false,
                'reason' => $reason,
                'message' => 'Post-Test belum dapat dikirim. Pastikan seluruh modul selesai dan jeda 3 hari telah terpenuhi.',
                'data' => [
                    'posttest_gate' => $gate,
                ],
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'answers' => ['required', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Format jawaban tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $questions = TestQuestion::postTest()->orderBy('id')->get();
        if ($questions->isEmpty()) {
            $questions = TestQuestion::orderBy('id')->get();
        }

        $answers = $request->input('answers');
        $rawAnswers = [];
        $totalRatio = 0.0;
        $correctCount = 0;

        foreach ($questions as $q) {
            $rawVal = $answers[$q->id] ?? null;
            $userAns = is_scalar($rawVal) ? strtoupper(trim((string) $rawVal)) : null;
            if ($userAns !== null && $userAns !== '') {
                $rawAnswers[$q->id] = $userAns;
            }

            $scored = $q->scoreAnswer($userAns);
            $totalRatio += $scored['ratio'];
            if ($scored['is_full_score']) {
                $correctCount++;
            }
        }

        $postScore = $questions->isNotEmpty()
            ? (int) round(($totalRatio / $questions->count()) * 100)
            : 0;

        $preScore = $eligibility->calculateAggregatePretestScore($user);
        $nGain = $eligibility->calculateNGain($preScore, (float) $postScore);
        $category = $eligibility->categorizeNGain($nGain);

        $posttest = DB::transaction(function () use ($user, $rawAnswers, $postScore, $nGain): ?EvaluationResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isMahasiswa() && (
                (bool) $lockedUser->posttest_completed
                || EvaluationResponse::where('user_id', $lockedUser->id)->where('type', 'post_test')->whereNull('module_number')->exists()
            )) {
                return null;
            }

            $created = EvaluationResponse::create([
                'user_id' => $lockedUser->id,
                'type' => 'post_test',
                'module_number' => null,
                'raw_answers' => $rawAnswers,
                'scores_per_module' => null,
                'total_score' => $postScore,
                'n_gain_score' => $nGain,
                'submitted_at' => now(),
            ]);

            $lockedUser->update([
                'posttest_completed' => true,
                'points' => (int) $lockedUser->points + 100,
            ]);

            return $created;
        });

        if ($posttest === null) {
            return response()->json([
                'success' => false,
                'reason' => 'already_completed',
                'message' => 'Post-Test hanya dapat dikerjakan satu kali.',
                'data' => [
                    'posttest_gate' => $eligibility->syncAllModulesCompletion($user->fresh()),
                ],
            ], 403);
        }

        GoogleSheetsSyncService::syncPosttestSubmission($user->fresh(), $posttest, $nGain);

        return response()->json([
            'success' => true,
            'message' => 'Post-Test selesai dikerjakan. Skor akhir dan N-Gain telah disimpan.',
            'data' => [
                'pretest_score' => $preScore,
                'posttest_score' => $postScore,
                'n_gain_score' => $nGain,
                'effectiveness_category' => $category,
                'correct_answers' => $correctCount,
                'total_questions' => $questions->count(),
                'points_earned' => 100,
            ],
        ]);
    }
}
