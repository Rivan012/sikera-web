<?php

namespace App\Http\Controllers;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\TestQuestion;
use App\Models\User;
use App\Services\EvaluationEligibilityService;
use App\Services\GoogleSheetsSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EvaluationController extends Controller
{
    public function showPretest(EvaluationEligibilityService $eligibility): Response
    {
        $user = Auth::user();
        $pretestStatus = $eligibility->getPretestStatus($user);
        $firstModule = EducationalModule::orderBy('module_number')->first(['id', 'module_number', 'title']);

        $questions = [];
        if ($pretestStatus['is_pretest_unlocked']) {
            $questions = TestQuestion::preTest()
                ->orderBy('id')
                ->get()
                ->map(fn (TestQuestion $q): array => [
                    'id' => $q->id,
                    'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                    'question_text' => $q->question_text,
                    'options' => $q->publicOptions(),
                ])
                ->all();
        }

        return Inertia::render('Evaluation/Pretest', [
            'pretestStatus' => $pretestStatus,
            'questions' => $questions,
            'firstModule' => $firstModule ? [
                'id' => $firstModule->id,
                'module_number' => $firstModule->module_number,
                'title' => $firstModule->title,
            ] : null,
            'justSubmittedPretest' => session()->get('pretest_result'),
        ]);
    }

    public function submitPretest(Request $request, EvaluationEligibilityService $eligibility): RedirectResponse
    {
        $user = Auth::user();

        if ($user->isMahasiswa() && $eligibility->getPretestStatus($user)['has_submitted_pretest']) {
            abort(403, 'Pre-Test hanya dapat dikerjakan satu kali.');
        }

        $questions = TestQuestion::preTest()->orderBy('id')->get();
        $submittedAnswers = $this->extractAnswers($request, $questions);

        if (count($submittedAnswers) < $questions->count()) {
            return back()->withErrors([
                'answers' => 'Mohon jawab seluruh pertanyaan Pre-Test sebelum melanjutkan.',
            ]);
        }

        $rawAnswers = [];
        $totalRatio = 0.0;
        $correctCount = 0;

        foreach ($questions as $q) {
            $ans = strtoupper((string) ($submittedAnswers[$q->id] ?? ''));
            $rawAnswers[$q->id] = $ans;
            $scored = $q->scoreAnswer($ans);
            $totalRatio += $scored['ratio'];
            if ($scored['is_full_score']) {
                $correctCount++;
            }
        }

        $totalScore = $questions->isNotEmpty()
            ? (int) round(($totalRatio / $questions->count()) * 100)
            : 0;

        $pretest = DB::transaction(function () use ($user, $rawAnswers, $totalScore): EvaluationResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isMahasiswa() && (
                (bool) $lockedUser->pretest_completed
                || EvaluationResponse::where('user_id', $lockedUser->id)->where('type', 'pre_test')->exists()
            )) {
                abort(403, 'Pre-Test hanya dapat dikerjakan satu kali.');
            }

            $created = EvaluationResponse::create([
                'user_id' => $lockedUser->id,
                'type' => 'pre_test',
                'module_number' => null,
                'raw_answers' => $rawAnswers,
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

        GoogleSheetsSyncService::syncPretestSubmission($user->fresh(), $pretest);

        return redirect()->route('pretest.show')
            ->with('success', 'Pre-Test selesai (Skor: '.$totalScore.'/100). Modul 1 kini terbuka untuk Anda pelajari.')
            ->with('pretest_result', [
                'score' => $totalScore,
                'correct_count' => $correctCount,
                'total_questions' => $questions->count(),
            ]);
    }

    public function showModulePretest(): RedirectResponse
    {
        return redirect()->route('pretest.show')
            ->with('info', 'Pre-Test kini dikerjakan satu kali di awal sebelum membuka Modul 1.');
    }

    public function submitModulePretest(): RedirectResponse
    {
        return redirect()->route('pretest.show');
    }

    public function showModulePosttest(): RedirectResponse
    {
        return redirect()->route('posttest.show')
            ->with('info', 'Post-Test dikerjakan secara terpadu 3 hari setelah seluruh modul selesai dipelajari.');
    }

    public function submitModulePosttest(): RedirectResponse
    {
        return redirect()->route('posttest.show');
    }

    public function showPosttest(EvaluationEligibilityService $eligibility): Response
    {
        $user = Auth::user();
        $gate = $eligibility->syncAllModulesCompletion($user);
        $preStatus = $eligibility->getPretestStatus($user);
        $preScore = $preStatus['score'] ?? 0.0;

        $questions = [];
        if ($gate['is_posttest_unlocked']) {
            $questionModels = TestQuestion::postTest()->orderBy('id')->get();
            if ($questionModels->isEmpty()) {
                $questionModels = TestQuestion::orderBy('id')->get();
            }

            $questions = $questionModels->map(fn (TestQuestion $q): array => [
                'id' => $q->id,
                'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                'question_text' => $q->question_text,
                'options' => $q->publicOptions(),
            ])->all();
        }

        $moduleModels = EducationalModule::with(['topics:id,educational_module_id'])
            ->orderBy('module_number')
            ->get();
        $accessMap = $eligibility->getModuleAccessMap($user, $moduleModels);

        $modulesProgress = $moduleModels->map(function (EducationalModule $m) use ($accessMap): array {
            $access = $accessMap[$m->id];

            return [
                'id' => $m->id,
                'module_number' => $m->module_number,
                'title' => $m->title,
                'completed_topics' => $access['completed_topics'],
                'total_topics' => $access['total_topics'],
                'is_completed' => $access['is_completed'],
                'is_locked' => $access['is_locked'],
                'lock_reason' => $access['lock_reason'],
                'required_module_number' => $access['required_module_number'],
            ];
        });

        return Inertia::render('Evaluation/Posttest', [
            'gate' => $gate,
            'preScore' => $preScore,
            'hasAnyPretest' => $preStatus['has_submitted_pretest'],
            'questions' => $questions,
            'modulesProgress' => $modulesProgress,
        ]);
    }

    public function submitPosttest(Request $request, EvaluationEligibilityService $eligibility): RedirectResponse
    {
        $user = Auth::user();
        $gate = $eligibility->syncAllModulesCompletion($user);

        if ($user->isMahasiswa() && $gate['has_completed_posttest']) {
            abort(403, 'Post-Test hanya dapat dikerjakan satu kali.');
        }

        if ($user->isMahasiswa() && ! $gate['is_posttest_unlocked']) {
            abort(403, 'Post-Test belum dapat dikerjakan. Selesaikan seluruh modul dan tunggu 3 hari sejak penyelesaian modul terakhir.');
        }

        $questions = TestQuestion::postTest()->orderBy('id')->get();
        if ($questions->isEmpty()) {
            $questions = TestQuestion::orderBy('id')->get();
        }

        $submittedAnswers = $this->extractAnswers($request, $questions);

        if (count($submittedAnswers) < $questions->count()) {
            return back()->withErrors([
                'answers' => 'Mohon jawab seluruh pertanyaan instrumen evaluasi Post-Test.',
            ]);
        }

        $rawAnswers = [];
        $totalRatio = 0.0;

        foreach ($questions as $q) {
            $ans = strtoupper((string) ($submittedAnswers[$q->id] ?? ''));
            $rawAnswers[$q->id] = $ans;
            $totalRatio += $q->scoreAnswerRatio($ans);
        }

        $postScore = $questions->isNotEmpty()
            ? (int) round(($totalRatio / $questions->count()) * 100)
            : 0;

        $preScore = $eligibility->calculateAggregatePretestScore($user);
        $nGain = $eligibility->calculateNGain($preScore, (float) $postScore);

        $posttest = DB::transaction(function () use ($user, $rawAnswers, $postScore, $nGain): EvaluationResponse {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isMahasiswa() && (
                (bool) $lockedUser->posttest_completed
                || EvaluationResponse::where('user_id', $lockedUser->id)->where('type', 'post_test')->whereNull('module_number')->exists()
            )) {
                abort(403, 'Post-Test hanya dapat dikerjakan satu kali.');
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

        GoogleSheetsSyncService::syncPosttestSubmission($user->fresh(), $posttest, $nGain);

        return redirect()->route('posttest.show')
            ->with('success', 'Post-Test berhasil diselesaikan (Skor Akhir: '.$postScore.'/100, N-Gain: '.$nGain.').');
    }

    /**
     * @param  Collection<int, TestQuestion>  $questions
     * @return array<int, string>
     */
    private function extractAnswers(Request $request, $questions): array
    {
        $answersPayload = $request->input('answers');
        $resolved = [];

        foreach ($questions as $q) {
            $val = is_array($answersPayload) && isset($answersPayload[$q->id])
                ? $answersPayload[$q->id]
                : $request->input('q_'.$q->id);

            if (is_scalar($val) && trim((string) $val) !== '') {
                $resolved[$q->id] = trim((string) $val);
            }
        }

        return $resolved;
    }
}
