<?php

namespace App\Services;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Support\Collection;

class EvaluationEligibilityService
{
    public const POSTTEST_DELAY_DAYS = 3;

    public function hasCompletedPretest(User $user): bool
    {
        if ($user->isAdmin() || (bool) $user->pretest_completed) {
            return true;
        }

        return EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->exists();
    }

    /**
     * Status pengerjaan Pre-Test awal terpadu (1x saja untuk mahasiswa).
     *
     * @return array{
     *     state: string,
     *     has_completed_pretest: bool,
     *     has_submitted_pretest: bool,
     *     is_pretest_unlocked: bool,
     *     score: float|null,
     *     submitted_at: string|null,
     *     submitted_at_label: string|null,
     *     total_questions: int
     * }
     */
    public function getPretestStatus(User $user): array
    {
        $responses = EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        $generalLatest = $responses->firstWhere('module_number', null);
        $perModuleLatest = $responses
            ->whereNotNull('module_number')
            ->unique('module_number');

        $score = null;
        $submittedAt = null;

        if ($generalLatest !== null) {
            $score = round((float) $generalLatest->total_score, 1);
            $submittedAt = $generalLatest->submitted_at;
        } elseif ($perModuleLatest->isNotEmpty()) {
            $score = round((float) $perModuleLatest->avg('total_score'), 1);
            $submittedAt = $perModuleLatest->first()?->submitted_at;
        }

        $hasSubmitted = $responses->isNotEmpty() || (bool) $user->pretest_completed;
        $isUnlocked = $user->isAdmin() || ! $hasSubmitted;

        return [
            'state' => $hasSubmitted ? 'completed' : 'ready',
            'has_completed_pretest' => $user->isAdmin() || $hasSubmitted,
            'has_submitted_pretest' => $hasSubmitted,
            'is_pretest_unlocked' => $isUnlocked,
            'score' => $score,
            'submitted_at' => $submittedAt?->toIso8601String(),
            'submitted_at_label' => $submittedAt?->format('d M Y, H:i'),
            'total_questions' => TestQuestion::preTest()->count(),
        ];
    }

    /**
     * Hitung status kunci berurutan setiap modul (Pre-Test -> Modul 1 -> Modul 2 -> ...).
     *
     * @param  Collection<int, EducationalModule>|null  $modules
     * @param  Collection<int, int>|null  $completedTopicIds
     * @return array<int, array{
     *     is_locked: bool,
     *     lock_reason: string|null,
     *     required_module_id: int|null,
     *     required_module_number: int|null,
     *     required_module_title: string|null,
     *     completed_topics: int,
     *     total_topics: int,
     *     is_completed: bool,
     *     next_module_id: int|null,
     *     next_module_number: int|null,
     *     next_module_title: string|null
     * }>
     */
    public function getModuleAccessMap(
        User $user,
        ?Collection $modules = null,
        ?Collection $completedTopicIds = null,
    ): array {
        $orderedModules = ($modules ?? EducationalModule::with(['topics:id,educational_module_id'])
            ->orderBy('module_number')
            ->get())->values();

        if ($completedTopicIds === null) {
            $allTopicIds = $orderedModules->flatMap(fn (EducationalModule $m) => $m->topics->pluck('id'))->values();
            $completedTopicIds = $allTopicIds->isEmpty()
                ? collect()
                : ModuleProgress::where('user_id', $user->id)
                    ->whereIn('module_topic_id', $allTopicIds)
                    ->where('is_completed', true)
                    ->pluck('module_topic_id')
                    ->flip();
        }

        $hasPretest = $this->hasCompletedPretest($user);
        $isAdmin = $user->isAdmin();
        $blockingModule = null;
        $accessMap = [];
        $count = $orderedModules->count();

        for ($i = 0; $i < $count; $i++) {
            /** @var EducationalModule $module */
            $module = $orderedModules[$i];
            /** @var EducationalModule|null $nextModule */
            $nextModule = $i + 1 < $count ? $orderedModules[$i + 1] : null;

            $topicIds = $module->topics->pluck('id');
            $totalTopics = $topicIds->count();
            $completedTopics = $topicIds->filter(fn ($id): bool => $completedTopicIds->has($id))->count();
            $isCompleted = $totalTopics > 0 && $completedTopics >= $totalTopics;

            $isLocked = false;
            $lockReason = null;
            $requiredModule = null;

            if (! $isAdmin) {
                if (! $hasPretest) {
                    $isLocked = true;
                    $lockReason = 'pretest_required';
                } elseif ($blockingModule !== null) {
                    $isLocked = true;
                    $lockReason = 'previous_module_incomplete';
                    $requiredModule = $blockingModule;
                }
            }

            $accessMap[$module->id] = [
                'is_locked' => $isLocked,
                'lock_reason' => $lockReason,
                'required_module_id' => $requiredModule?->id,
                'required_module_number' => $requiredModule?->module_number,
                'required_module_title' => $requiredModule?->title,
                'completed_topics' => $completedTopics,
                'total_topics' => $totalTopics,
                'is_completed' => $isCompleted,
                'next_module_id' => $nextModule?->id,
                'next_module_number' => $nextModule?->module_number,
                'next_module_title' => $nextModule?->title,
            ];

            if ($blockingModule === null && $totalTopics > 0 && ! $isCompleted) {
                $blockingModule = $module;
            }
        }

        return $accessMap;
    }

    /**
     * @return array{
     *     is_locked: bool,
     *     lock_reason: string|null,
     *     required_module_id: int|null,
     *     required_module_number: int|null,
     *     required_module_title: string|null,
     *     completed_topics: int,
     *     total_topics: int,
     *     is_completed: bool,
     *     next_module_id: int|null,
     *     next_module_number: int|null,
     *     next_module_title: string|null
     * }
     */
    public function getModuleAccess(User $user, EducationalModule $module): array
    {
        $map = $this->getModuleAccessMap($user);

        return $map[$module->id] ?? [
            'is_locked' => ! $this->hasCompletedPretest($user),
            'lock_reason' => $this->hasCompletedPretest($user) ? null : 'pretest_required',
            'required_module_id' => null,
            'required_module_number' => null,
            'required_module_title' => null,
            'completed_topics' => 0,
            'total_topics' => 0,
            'is_completed' => false,
            'next_module_id' => null,
            'next_module_number' => null,
            'next_module_title' => null,
        ];
    }

    /**
     * Sinkronisasi status ketuntasan seluruh modul mahasiswa dan hitung jeda 3 hari Post-Test.
     *
     * @return array{
     *     state: string,
     *     total_modules: int,
     *     completed_modules: int,
     *     total_topics: int,
     *     completed_topics: int,
     *     all_modules_completed: bool,
     *     all_modules_completed_at: string|null,
     *     posttest_available_at: string|null,
     *     is_posttest_unlocked: bool,
     *     remaining_seconds: int,
     *     delay_days: int,
     *     has_completed_posttest: bool,
     *     latest_posttest: array{total_score: int, pre_score: float, n_gain_score: float|null, effectiveness_category: string, submitted_at: string|null}|null
     * }
     */
    public function syncAllModulesCompletion(User $user): array
    {
        $modules = EducationalModule::with(['topics:id,educational_module_id'])
            ->orderBy('module_number')
            ->get();

        $activeModules = $modules->filter(fn (EducationalModule $m): bool => $m->topics->isNotEmpty());
        $allTopicIds = $activeModules->flatMap(fn (EducationalModule $m) => $m->topics->pluck('id'))->values();

        $completedTopicIds = $allTopicIds->isEmpty()
            ? collect()
            : ModuleProgress::where('user_id', $user->id)
                ->whereIn('module_topic_id', $allTopicIds)
                ->where('is_completed', true)
                ->pluck('module_topic_id')
                ->flip();

        $completedModules = $activeModules->filter(function (EducationalModule $mod) use ($completedTopicIds): bool {
            return $mod->topics->every(fn ($topic): bool => $completedTopicIds->has($topic->id));
        })->count();

        $totalModules = $activeModules->count();
        $totalTopics = $allTopicIds->count();
        $completedTopics = $completedTopicIds->count();
        $allCompleted = $totalTopics > 0 && $completedTopics >= $totalTopics;

        $latestPosttestModel = EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'post_test')
            ->whereNull('module_number')
            ->latest('submitted_at')
            ->first();

        $hasCompletedPosttest = (bool) $latestPosttestModel || (bool) $user->posttest_completed;

        if ($user->isMahasiswa()) {
            if ($allCompleted && $user->all_modules_completed_at === null) {
                $user->forceFill(['all_modules_completed_at' => now()])->save();
            } elseif (! $allCompleted && ! $hasCompletedPosttest && $user->all_modules_completed_at !== null) {
                $user->forceFill(['all_modules_completed_at' => null])->save();
            }
        }

        $completedAt = $user->all_modules_completed_at;
        $availableAt = $completedAt?->copy()->addDays(self::POSTTEST_DELAY_DAYS);

        $now = now();
        $remainingSeconds = ($allCompleted && $availableAt && $now->lessThan($availableAt))
            ? max(1, (int) ceil($now->diffInSeconds($availableAt, false)))
            : 0;

        $isUnlocked = $user->isAdmin()
            || (! $hasCompletedPosttest && $allCompleted && $availableAt !== null && $now->greaterThanOrEqualTo($availableAt));

        $state = 'locked_incomplete';
        if ($hasCompletedPosttest) {
            $state = 'completed';
        } elseif ($isUnlocked) {
            $state = 'ready';
        } elseif ($allCompleted) {
            $state = 'waiting_delay';
        }

        $preScore = $this->calculateAggregatePretestScore($user);
        $latestPosttest = null;
        if ($latestPosttestModel) {
            $nGain = $latestPosttestModel->n_gain_score ?? $this->calculateNGain($preScore, (float) $latestPosttestModel->total_score);
            $latestPosttest = [
                'total_score' => (int) $latestPosttestModel->total_score,
                'pre_score' => $preScore,
                'n_gain_score' => $nGain,
                'effectiveness_category' => $this->categorizeNGain($nGain),
                'submitted_at' => $latestPosttestModel->submitted_at?->toIso8601String(),
            ];
        }

        return [
            'state' => $state,
            'total_modules' => $totalModules,
            'completed_modules' => $completedModules,
            'total_topics' => $totalTopics,
            'completed_topics' => $completedTopics,
            'all_modules_completed' => $allCompleted,
            'all_modules_completed_at' => $completedAt?->toIso8601String(),
            'posttest_available_at' => $availableAt?->toIso8601String(),
            'is_posttest_unlocked' => $isUnlocked,
            'remaining_seconds' => $remainingSeconds,
            'delay_days' => self::POSTTEST_DELAY_DAYS,
            'has_completed_posttest' => $hasCompletedPosttest,
            'latest_posttest' => $latestPosttest,
        ];
    }

    /**
     * Ambil ringkasan skor Pre-Test per modul milik seorang pengguna dalam satu kueri.
     *
     * @return array{
     *     by_module: array<int, array{score: int, submitted_at: ?string}>,
     *     general_score: ?int,
     *     avg_score: ?float,
     *     completed_count: int
     * }
     */
    public function getPretestScoresByModule(User $user): array
    {
        $responses = EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        $byModule = [];
        $generalScore = null;

        foreach ($responses as $response) {
            if ($response->module_number !== null) {
                $moduleNumber = (int) $response->module_number;
                if (! isset($byModule[$moduleNumber])) {
                    $byModule[$moduleNumber] = [
                        'score' => (int) $response->total_score,
                        'submitted_at' => $response->submitted_at?->format('d M Y, H:i'),
                    ];
                }
            } elseif ($generalScore === null) {
                $generalScore = (int) $response->total_score;
            }
        }

        if ($byModule !== []) {
            $scores = array_column($byModule, 'score');
            $avgScore = round(array_sum($scores) / count($scores), 1);
            $completedCount = count($byModule);
        } elseif ($generalScore !== null) {
            $avgScore = (float) $generalScore;
            $completedCount = 1;
        } else {
            $avgScore = null;
            $completedCount = 0;
        }

        return [
            'by_module' => $byModule,
            'general_score' => $generalScore,
            'avg_score' => $avgScore,
            'completed_count' => $completedCount,
        ];
    }

    /**
     * @param  array{
     *     by_module: array<int, array{score: int, submitted_at: ?string}>,
     *     general_score: ?int,
     *     avg_score: ?float,
     *     completed_count: int
     * }  $preSummary
     */
    public function resolveModulePretestScore(array $preSummary, int $moduleNumber): ?int
    {
        if (isset($preSummary['by_module'][$moduleNumber])) {
            return $preSummary['by_module'][$moduleNumber]['score'];
        }

        return $preSummary['general_score'];
    }

    /**
     * Ringkas skor Pre-Test, Post-Test, dan N-Gain untuk sekumpulan pengguna dalam satu kueri.
     *
     * @param  iterable<int>  $userIds
     * @return array<int, array{
     *     avg_pre_score: ?float,
     *     pretest_count: int,
     *     pre_by_module: array<int, int>,
     *     post_score: ?int,
     *     n_gain_score: ?float,
     *     effectiveness_category: ?string
     * }>
     */
    public function summarizeUsersEvaluations(iterable $userIds): array
    {
        $ids = [];
        foreach ($userIds as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $ids[$intId] = $intId;
            }
        }

        if ($ids === []) {
            return [];
        }

        $grouped = EvaluationResponse::query()
            ->whereIn('user_id', array_values($ids))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('user_id');

        $summaries = [];

        foreach ($ids as $userId) {
            $rows = $grouped->get($userId, collect());
            $preByModule = [];
            $generalPre = null;
            $generalPost = null;
            $anyPost = null;

            foreach ($rows as $row) {
                if ($row->type === 'pre_test') {
                    if ($row->module_number !== null) {
                        $modNum = (int) $row->module_number;
                        if (! isset($preByModule[$modNum])) {
                            $preByModule[$modNum] = (int) $row->total_score;
                        }
                    } elseif ($generalPre === null) {
                        $generalPre = (int) $row->total_score;
                    }
                } elseif ($row->type === 'post_test') {
                    if ($row->module_number === null && $generalPost === null) {
                        $generalPost = $row;
                    }
                    if ($anyPost === null) {
                        $anyPost = $row;
                    }
                }
            }

            if ($preByModule !== []) {
                $avgPre = round(array_sum($preByModule) / count($preByModule), 1);
                $preCount = count($preByModule);
            } elseif ($generalPre !== null) {
                $avgPre = (float) $generalPre;
                $preCount = 1;
            } else {
                $avgPre = null;
                $preCount = 0;
            }

            $postRow = $generalPost ?? $anyPost;
            $postScore = $postRow !== null ? (int) $postRow->total_score : null;
            $nGain = null;
            if ($postRow !== null) {
                $nGain = $postRow->n_gain_score !== null
                    ? (float) $postRow->n_gain_score
                    : ($avgPre !== null ? $this->calculateNGain($avgPre, (float) $postScore) : null);
            }

            $summaries[$userId] = [
                'avg_pre_score' => $avgPre,
                'pretest_count' => $preCount,
                'pre_by_module' => $preByModule,
                'post_score' => $postScore,
                'n_gain_score' => $nGain,
                'effectiveness_category' => $nGain !== null ? $this->categorizeNGain($nGain) : null,
            ];
        }

        return $summaries;
    }

    /**
     * Hitung rata-rata skor Pre-Test keseluruhan dari Pre-Test tiap modul milik mahasiswa.
     */
    public function calculateAggregatePretestScore(User $user): float
    {
        $responses = EvaluationResponse::where('user_id', $user->id)
            ->where('type', 'pre_test')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        if ($responses->isEmpty()) {
            return 0.0;
        }

        $perModuleLatest = $responses
            ->whereNotNull('module_number')
            ->unique('module_number');

        if ($perModuleLatest->isNotEmpty()) {
            return round((float) $perModuleLatest->avg('total_score'), 1);
        }

        $generalLatest = $responses->firstWhere('module_number', null);

        return $generalLatest ? round((float) $generalLatest->total_score, 1) : 0.0;
    }

    public function calculateNGain(float $preScore, float $postScore): float
    {
        if ((100.0 - $preScore) <= 0.0) {
            return $postScore >= 100.0 ? 1.0 : 0.0;
        }

        return round(($postScore - $preScore) / (100.0 - $preScore), 3);
    }

    public function categorizeNGain(?float $nGain): string
    {
        if ($nGain === null) {
            return 'Rendah';
        }

        if ($nGain >= 0.7) {
            return 'Tinggi';
        }

        if ($nGain >= 0.3) {
            return 'Sedang';
        }

        return 'Rendah';
    }
}
