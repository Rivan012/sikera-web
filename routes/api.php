<?php

use App\Http\Controllers\Api\AdminTestQuestionApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CaseAndForumController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EvaluationApiController;
use App\Http\Controllers\Api\GamificationController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\ModuleTopicQuizController;
use App\Http\Controllers\Api\ModuleTopicVideoController;
use App\Http\Controllers\Api\PosterController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\SelfCareController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SIKERA REST API Routes (Mobile Version / Flutter Backend)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // 1. Health & Ping
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'SIKERA Mobile API v1 is active and ready.',
            'timestamp' => now()->toIso8601String(),
        ]);
    });

    // 2. Autentikasi Publik
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // 3. Panduan Publik & Kalkulator Simulasi
    Route::get('/selfcare/guides/blood', [SelfCareController::class, 'bloodGuide']);
    Route::get('/selfcare/guides/hygiene', [SelfCareController::class, 'hygieneGuide']);
    Route::post('/selfcare/period/calculate', [SelfCareController::class, 'calculatePeriod']);
    Route::post('/selfcare/period/walidd/calculate', [SelfCareController::class, 'calculateWalidd']);
    Route::post('/selfcare/period/pbac/calculate', [SelfCareController::class, 'calculatePbac']);

    // 3.1 Banner Modul Edukasi (Publik & CORS)
    Route::get('/modules/{id}/banner', [ModuleController::class, 'getBanner']);
    Route::get('/modules/{id}/banner.svg', [ModuleController::class, 'getBanner']);

    // 4. Endpoint Terproteksi (Bearer Token Sanctum)
    Route::middleware(['auth:sanctum', 'can:use-active-account'])->group(function () {

        // 4.1 Auth & Profil
        Route::prefix('auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/me', [ProfileController::class, 'updateApi']);
            Route::put('/biodata', [AuthController::class, 'updateBiodata']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });

        // 4.2 Beranda / Dashboard Mobile
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // 4.3 Modul Edukasi & Pre-Test Per Modul
        Route::prefix('modules')->group(function () {
            Route::get('/', [ModuleController::class, 'index']);
            Route::post('/', [ModuleController::class, 'store']);
            Route::post('/import', [ModuleController::class, 'importExcel']);
            Route::get('/{id}', [ModuleController::class, 'show']);
            Route::delete('/{id}', [ModuleController::class, 'destroy']);
            Route::get('/{id}/pretest', [ModuleController::class, 'getPretestQuestions']);
            Route::post('/{id}/pretest', [ModuleController::class, 'submitPretest']);
            Route::post('/{id}/topics', [ModuleController::class, 'storeTopic']);
            Route::get('/{id}/topic/{topicId}', [ModuleController::class, 'readTopic']);
            Route::match(['put', 'patch'], '/{id}/topic/{topicId}', [ModuleController::class, 'updateTopic']);
            Route::delete('/{id}/topic/{topicId}', [ModuleController::class, 'destroyTopic']);
            Route::get('/{id}/topic/{topicId}/pdf', [ModuleController::class, 'streamTopicPdf']);
            Route::get('/{id}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'showForStudent']);
            Route::post('/{id}/topic/{topicId}/quiz/attempts', [ModuleTopicQuizController::class, 'submitAttempt']);
            Route::get('/{id}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'showForStudent']);
            Route::get('/{id}/posttest', [ModuleController::class, 'getPosttestQuestions']);
            Route::post('/{id}/posttest', [ModuleController::class, 'submitPosttest']);
        });

        // 4.3a Pre-Test Awal Terpadu (1x Saja Sebelum Modul 1 Terbuka)
        Route::prefix('pretest')->group(function () {
            Route::get('/status', [EvaluationApiController::class, 'pretestStatus']);
            Route::get('/', [EvaluationApiController::class, 'getPretestQuestions']);
            Route::post('/', [EvaluationApiController::class, 'submitPretest']);
        });

        // 4.3b Post-Test Akhir Terpadu (Terbuka 3 Hari Setelah Semua Modul Selesai, 1x Saja)
        Route::prefix('posttest')->group(function () {
            Route::get('/status', [EvaluationApiController::class, 'status']);
            Route::get('/', [EvaluationApiController::class, 'getQuestions']);
            Route::post('/', [EvaluationApiController::class, 'submit']);
        });

        // 4.3c Pengelolaan Soal Pre-Test & Post-Test (Bank Umum, Khusus Admin) & Urutan Subbab
        Route::prefix('admin')->group(function () {
            Route::put('/modules/{id}/topics/reorder', [ModuleController::class, 'reorderTopics']);
            Route::get('/modules/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'showForAdmin']);
            Route::put('/modules/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'saveForAdmin']);
            Route::delete('/modules/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'destroyForAdmin']);
            Route::get('/modules/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'showForAdmin']);
            Route::put('/modules/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'saveForAdmin']);
            Route::delete('/modules/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'destroyForAdmin']);

            Route::get('/pretest-questions/template', [AdminTestQuestionApiController::class, 'downloadPretestTemplate']);
            Route::post('/pretest-questions/import', [AdminTestQuestionApiController::class, 'importPretest']);
            Route::get('/pretest-questions', [AdminTestQuestionApiController::class, 'indexPretest']);
            Route::post('/pretest-questions', [AdminTestQuestionApiController::class, 'storePretest']);
            Route::put('/pretest-questions/{id}', [AdminTestQuestionApiController::class, 'updatePretest']);
            Route::delete('/pretest-questions/{id}', [AdminTestQuestionApiController::class, 'destroyPretest']);

            Route::get('/posttest-questions/template', [AdminTestQuestionApiController::class, 'downloadPosttestTemplate']);
            Route::post('/posttest-questions/import', [AdminTestQuestionApiController::class, 'importPosttest']);
            Route::get('/posttest-questions', [AdminTestQuestionApiController::class, 'indexPosttest']);
            Route::post('/posttest-questions', [AdminTestQuestionApiController::class, 'storePosttest']);
            Route::put('/posttest-questions/{id}', [AdminTestQuestionApiController::class, 'updatePosttest']);
            Route::delete('/posttest-questions/{id}', [AdminTestQuestionApiController::class, 'destroyPosttest']);
        });

        // 4.4 Self-Care Tools (Period Tracker, IMT, Prediksi Menstruasi)
        Route::prefix('selfcare')->group(function () {
            Route::get('/summary', [SelfCareController::class, 'summary']);
            Route::post('/period', [SelfCareController::class, 'storePeriod']);
            Route::get('/period/history', [SelfCareController::class, 'periodHistory']);
            Route::get('/period/prediction', [SelfCareController::class, 'periodPrediction']);
            Route::post('/bmi', [SelfCareController::class, 'storeBmi']);
            Route::get('/bmi/history', [SelfCareController::class, 'bmiHistory']);
        });

        // 4.5 Projek Visual Poster Kaspro
        Route::prefix('posters')->group(function () {
            Route::get('/', [PosterController::class, 'index']);
            Route::post('/{id}/download', [PosterController::class, 'download']);
            Route::post('/{id}/share', [PosterController::class, 'share']);
        });

        // 4.6 Studi Kasus & Diskusi Forum Anonim
        Route::get('/cases', [CaseAndForumController::class, 'getCases']);
        Route::get('/cases/{id}', [CaseAndForumController::class, 'getCaseDetail']);

        Route::prefix('forum')->group(function () {
            Route::get('/', [CaseAndForumController::class, 'getThreads']);
            Route::post('/', [CaseAndForumController::class, 'createThread']);
            Route::get('/{id}', [CaseAndForumController::class, 'getThreadDetail']);
            Route::post('/{id}/reply', [CaseAndForumController::class, 'replyThread']);
        });

        // 4.7 Gamifikasi & Retensi Harian
        Route::prefix('gamification')->group(function () {
            Route::get('/diary', [GamificationController::class, 'getDiary']);
            Route::post('/diary', [GamificationController::class, 'storeDiary']);
        });

        // 4.8 Rating Aplikasi (1 rating per pengguna, rentang 1-5)
        Route::post('/rating', [RatingController::class, 'store']);
    });
});
