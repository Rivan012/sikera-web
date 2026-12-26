<?php

use App\Http\Controllers\Api\AdminDashboardApiController;
use App\Http\Controllers\Api\AdminEvaluationApiController;
use App\Http\Controllers\Api\AdminHotlineApiController;
use App\Http\Controllers\Api\AdminLegalDocumentApiController;
use App\Http\Controllers\Api\AdminModuleApiController;
use App\Http\Controllers\Api\AdminPosterApiController;
use App\Http\Controllers\Api\AdminRatingApiController;
use App\Http\Controllers\Api\AdminSheetApiController;
use App\Http\Controllers\Api\AdminTestQuestionApiController;
use App\Http\Controllers\Api\AdminUserApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CaseAndForumController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EvaluationApiController;
use App\Http\Controllers\Api\GamificationController;
use App\Http\Controllers\Api\HotlineController;
use App\Http\Controllers\Api\LegalDocumentApiController;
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

    // 3.2 Direktori Layanan Publik (Sinkron dengan Landing Page)
    Route::get('/hotlines', [HotlineController::class, 'index']);

    // 4. Endpoint Terproteksi (Bearer Token Sanctum)
    Route::middleware(['auth:sanctum', 'can:use-active-account'])->group(function () {

        // 4.1 Auth & Profil
        Route::prefix('auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/me', [ProfileController::class, 'updateApi']);
            Route::get('/biodata', [AuthController::class, 'showBiodata']);
            Route::match(['put', 'post'], '/biodata', [AuthController::class, 'updateBiodata']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });

        // 4.2 Beranda / Dashboard Mobile
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // 4.3 Modul Edukasi & Materi Mahasiswa
        Route::prefix('modules')->group(function () {
            Route::get('/', [ModuleController::class, 'index']);
            Route::get('/{id}', [ModuleController::class, 'show']);
            Route::get('/{id}/pretest', [ModuleController::class, 'getPretestQuestions']);
            Route::post('/{id}/pretest', [ModuleController::class, 'submitPretest']);
            Route::get('/{id}/topic/{topicId}', [ModuleController::class, 'readTopic']);
            Route::get('/{id}/topic/{topicId}/pdf', [ModuleController::class, 'streamTopicPdf']);
            Route::get('/{id}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'showForStudent']);
            Route::post('/{id}/topic/{topicId}/quiz/attempts', [ModuleTopicQuizController::class, 'submitAttempt']);
            Route::get('/{id}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'showForStudent']);
            Route::get('/{id}/topic/{topicId}/videos', [ModuleTopicVideoController::class, 'showForStudent']);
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

        // 4.9 Dokumen Legal & Persetujuan Pengguna (GET dokumen/PDF & POST persetujuan wajib 3 dokumen)
        Route::prefix('legal-documents')->group(function () {
            Route::get('/', [LegalDocumentApiController::class, 'index']);
            Route::post('/consent', [LegalDocumentApiController::class, 'storeConsent']);
            Route::get('/{identifier}/pdf', [LegalDocumentApiController::class, 'streamPdf']);
            Route::get('/{identifier}', [LegalDocumentApiController::class, 'show']);
        });

        // 5. Endpoint Khusus Admin (/api/v1/admin/*)
        Route::prefix('admin')->middleware('can:access-admin')->group(function () {
            // 5.1 Dashboard Ringkasan Admin
            Route::get('/dashboard', [AdminDashboardApiController::class, 'index']);

            // 5.2 Manajemen Pengguna (CRUD)
            Route::prefix('users')->group(function () {
                Route::get('/', [AdminUserApiController::class, 'index']);
                Route::post('/', [AdminUserApiController::class, 'store']);
                Route::get('/{user}', [AdminUserApiController::class, 'show'])->whereNumber('user');
                Route::match(['put', 'patch'], '/{user}', [AdminUserApiController::class, 'update'])->whereNumber('user');
                Route::delete('/{user}', [AdminUserApiController::class, 'destroy'])->whereNumber('user');
            });

            // 5.3 Manajemen Modul Edukasi, Subbab PDF, Banner, Kuis, & Video
            Route::prefix('modules')->group(function () {
                Route::get('/', [AdminModuleApiController::class, 'index']);
                Route::get('/template', [AdminModuleApiController::class, 'downloadTemplate']);
                Route::get('/preview-banner', [AdminModuleApiController::class, 'previewBannerSvg']);
                Route::post('/import', [AdminModuleApiController::class, 'importExcel']);
                Route::post('/', [AdminModuleApiController::class, 'store']);
                Route::get('/{id}', [AdminModuleApiController::class, 'show'])->whereNumber('id');
                Route::delete('/{id}', [AdminModuleApiController::class, 'destroy'])->whereNumber('id');
                Route::post('/{id}/banner', [AdminModuleApiController::class, 'updateBanner'])->whereNumber('id');
                Route::put('/{id}/topics/reorder', [AdminModuleApiController::class, 'reorderTopics'])->whereNumber('id');
                Route::post('/{id}/topics', [AdminModuleApiController::class, 'storeTopic'])->whereNumber('id');
                Route::match(['put', 'patch'], '/{id}/topic/{topicId}', [AdminModuleApiController::class, 'updateTopic'])
                    ->whereNumber(['id', 'topicId']);
                Route::delete('/{id}/topic/{topicId}', [AdminModuleApiController::class, 'destroyTopic'])
                    ->whereNumber(['id', 'topicId']);
                Route::get('/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'showForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::put('/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'saveForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::delete('/{moduleId}/topic/{topicId}/quiz', [ModuleTopicQuizController::class, 'destroyForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::get('/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'showForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::put('/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'saveForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::delete('/{moduleId}/topic/{topicId}/video', [ModuleTopicVideoController::class, 'destroyForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::get('/{moduleId}/topic/{topicId}/videos', [ModuleTopicVideoController::class, 'showForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::put('/{moduleId}/topic/{topicId}/videos', [ModuleTopicVideoController::class, 'saveForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::post('/{moduleId}/topic/{topicId}/videos', [ModuleTopicVideoController::class, 'storeForAdmin'])
                    ->whereNumber(['moduleId', 'topicId']);
                Route::delete('/{moduleId}/topic/{topicId}/videos/{videoId}', [ModuleTopicVideoController::class, 'destroyItemForAdmin'])
                    ->whereNumber(['moduleId', 'topicId', 'videoId']);
            });

            // 5.4 Manajemen Bank Soal Pre-Test & Post-Test (Bank Umum)
            Route::get('/pretest-questions/template', [AdminTestQuestionApiController::class, 'downloadPretestTemplate']);
            Route::post('/pretest-questions/import', [AdminTestQuestionApiController::class, 'importPretest']);
            Route::get('/pretest-questions', [AdminTestQuestionApiController::class, 'indexPretest']);
            Route::post('/pretest-questions', [AdminTestQuestionApiController::class, 'storePretest']);
            Route::put('/pretest-questions/{id}', [AdminTestQuestionApiController::class, 'updatePretest'])->whereNumber('id');
            Route::delete('/pretest-questions/{id}', [AdminTestQuestionApiController::class, 'destroyPretest'])->whereNumber('id');

            Route::get('/posttest-questions/template', [AdminTestQuestionApiController::class, 'downloadPosttestTemplate']);
            Route::post('/posttest-questions/import', [AdminTestQuestionApiController::class, 'importPosttest']);
            Route::get('/posttest-questions', [AdminTestQuestionApiController::class, 'indexPosttest']);
            Route::post('/posttest-questions', [AdminTestQuestionApiController::class, 'storePosttest']);
            Route::put('/posttest-questions/{id}', [AdminTestQuestionApiController::class, 'updatePosttest'])->whereNumber('id');
            Route::delete('/posttest-questions/{id}', [AdminTestQuestionApiController::class, 'destroyPosttest'])->whereNumber('id');

            // 5.5 Manajemen Poster Visual Kaspro
            Route::prefix('posters')->group(function () {
                Route::get('/', [AdminPosterApiController::class, 'index']);
                Route::post('/', [AdminPosterApiController::class, 'store']);
                Route::get('/{poster}', [AdminPosterApiController::class, 'show'])->whereNumber('poster');
                Route::match(['put', 'patch'], '/{poster}', [AdminPosterApiController::class, 'update'])->whereNumber('poster');
                Route::delete('/{poster}', [AdminPosterApiController::class, 'destroy'])->whereNumber('poster');
            });

            // 5.6 Analisis & Lembar Jawaban Evaluasi + Export Excel
            Route::prefix('evaluations')->group(function () {
                Route::get('/export', [AdminEvaluationApiController::class, 'exportExcel']);
                Route::get('/', [AdminEvaluationApiController::class, 'index']);
                Route::get('/{id}', [AdminEvaluationApiController::class, 'show'])->whereNumber('id');
            });

            // 5.7 Lembar Data Google Sheets & Sync Logs
            Route::get('/sheets', [AdminSheetApiController::class, 'index']);

            // 5.8 Manajemen Rating Aplikasi
            Route::prefix('ratings')->group(function () {
                Route::get('/', [AdminRatingApiController::class, 'index']);
                Route::post('/', [AdminRatingApiController::class, 'store']);
                Route::get('/{rating}', [AdminRatingApiController::class, 'show'])->whereNumber('rating');
                Route::match(['put', 'patch'], '/{rating}', [AdminRatingApiController::class, 'update'])->whereNumber('rating');
                Route::delete('/{rating}', [AdminRatingApiController::class, 'destroy'])->whereNumber('rating');
            });

            // 5.9 Manajemen Direktori Layanan (Landing Page)
            Route::prefix('hotlines')->group(function () {
                Route::get('/', [AdminHotlineApiController::class, 'index']);
                Route::post('/', [AdminHotlineApiController::class, 'store']);
                Route::get('/{hotline}', [AdminHotlineApiController::class, 'show'])->whereNumber('hotline');
                Route::match(['put', 'patch'], '/{hotline}', [AdminHotlineApiController::class, 'update'])->whereNumber('hotline');
                Route::delete('/{hotline}', [AdminHotlineApiController::class, 'destroy'])->whereNumber('hotline');
            });

            // 5.10 Manajemen Dokumen Legal & PSP (Syarat & Ketentuan, Kebijakan Privasi, Informed Consent & PSP)
            Route::prefix('legal-documents')->group(function () {
                Route::get('/', [AdminLegalDocumentApiController::class, 'index']);
                Route::post('/', [AdminLegalDocumentApiController::class, 'store']);
                Route::get('/{legalDocument}/pdf', [AdminLegalDocumentApiController::class, 'streamPdf'])->whereNumber('legalDocument');
                Route::get('/{legalDocument}', [AdminLegalDocumentApiController::class, 'show'])->whereNumber('legalDocument');
                Route::match(['put', 'patch'], '/{legalDocument}', [AdminLegalDocumentApiController::class, 'update'])->whereNumber('legalDocument');
                Route::delete('/{legalDocument}', [AdminLegalDocumentApiController::class, 'destroy'])->whereNumber('legalDocument');
            });
        });
    });
});
