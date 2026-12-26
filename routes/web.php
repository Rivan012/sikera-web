<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminEvaluationController;
use App\Http\Controllers\AdminHotlineController;
use App\Http\Controllers\AdminLegalDocumentController;
use App\Http\Controllers\AdminModuleController;
use App\Http\Controllers\AdminPosterController;
use App\Http\Controllers\AdminRatingController;
use App\Http\Controllers\AdminSheetController;
use App\Http\Controllers\AdminTestQuestionController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CaseStudyController;
use App\Http\Controllers\EducationalModuleController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\GamificationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalDocumentController;
use App\Http\Controllers\MahasiswaDashboardController;
use App\Http\Controllers\PosterController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SelfCareController;
use Illuminate\Support\Facades\Route;

// 1. Akses Awal
Route::get('/', LandingController::class)->name('home');

// Login Google
Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/start', [GoogleController::class, 'start'])->name('google.start');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::post('/force-logout', [AuthController::class, 'forceLogout'])->name('force.logout');

Route::middleware(['auth', 'can:use-active-account'])->group(function () {
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');

    // Pengalihan umum otomatis sesuai role (Pre-Test kini per modul sebelum akses materi)
    Route::get('/dashboard', function () {
        $user = auth()->user();
        if ($user->isMahasiswa()) {
            if (! $user->is_biodata_filled) {
                return redirect()->route('biodata.show');
            }

            return redirect()->route('mahasiswa.dashboard');
        }

        return redirect()->route('admin.dashboard');
    })->name('dashboard');

    // Biodata Mahasiswa
    Route::get('/biodata', [AuthController::class, 'showBiodata'])->name('biodata.show');
    Route::post('/biodata', [AuthController::class, 'saveBiodata'])->name('biodata.save');

    // Research Evaluation (Pre-Test Awal 1x & Post-Test Terpadu 1x Setelah 3 Hari Semua Modul Selesai)
    Route::get('/pretest', [EvaluationController::class, 'showPretest'])->name('pretest.show');
    Route::post('/pretest', [EvaluationController::class, 'submitPretest'])->name('pretest.submit');
    Route::get('/posttest', [EvaluationController::class, 'showPosttest'])->name('posttest.show');
    Route::post('/posttest', [EvaluationController::class, 'submitPosttest'])->name('posttest.submit');

    // Mahasiswa Menu Utama
    Route::get('/mahasiswa/dashboard', [MahasiswaDashboardController::class, 'index'])->name('mahasiswa.dashboard');

    // I1: Modul Edukasi Flipbook PDF & Pre-Test per Modul
    Route::get('/modules', [EducationalModuleController::class, 'index'])->name('modules.index');
    Route::get('/modules/{id}', [EducationalModuleController::class, 'show'])->name('modules.show');
    Route::get('/modules/{id}/pretest', [EvaluationController::class, 'showModulePretest'])->name('modules.pretest.show');
    Route::post('/modules/{id}/pretest', [EvaluationController::class, 'submitModulePretest'])->name('modules.pretest.submit');
    Route::get('/modules/{id}/posttest', [EvaluationController::class, 'showModulePosttest'])->name('modules.posttest.show');
    Route::post('/modules/{id}/posttest', [EvaluationController::class, 'submitModulePosttest'])->name('modules.posttest.submit');
    Route::get('/modules/{moduleId}/topic/{topicId}', [EducationalModuleController::class, 'showTopic'])->name('modules.topic');
    Route::post('/modules/{moduleId}/topic/{topicId}/quiz', [EducationalModuleController::class, 'submitTopicQuiz'])->name('modules.topic.quiz.submit');
    Route::get('/modules/{moduleId}/topic/{topicId}/pdf', [EducationalModuleController::class, 'streamTopicPdf'])->name('modules.topic.pdf');

    // I2: Projek Visual Poster Kaspro
    Route::get('/posters', [PosterController::class, 'index'])->name('posters.index');
    Route::post('/posters/{id}/download', [PosterController::class, 'download'])->name('posters.download');
    Route::post('/posters/{id}/share', [PosterController::class, 'share'])->name('posters.share');

    // I3: Kalender Haid, Macam Darah & IMT
    Route::get('/selfcare', [SelfCareController::class, 'index'])->name('selfcare.index');
    Route::post('/selfcare/period', [SelfCareController::class, 'storePeriod'])->name('selfcare.period.store');
    Route::post('/selfcare/bmi', [SelfCareController::class, 'storeBmi'])->name('selfcare.bmi.store');
    Route::get('/selfcare/blood-guide', [SelfCareController::class, 'bloodGuide'])->name('selfcare.blood_guide');
    Route::get('/selfcare/hygiene-guide', [SelfCareController::class, 'hygieneGuide'])->name('selfcare.hygiene_guide');

    // I4: Diskusi Anonim & Studi Kasus Mahasiswa
    Route::get('/forum', [ForumController::class, 'index'])->name('forum.index');
    Route::get('/forum/create', [ForumController::class, 'create'])->name('forum.create');
    Route::post('/forum', [ForumController::class, 'store'])->name('forum.store');
    Route::get('/forum/{id}', [ForumController::class, 'show'])->name('forum.show');
    Route::post('/forum/{id}/reply', [ForumController::class, 'reply'])->name('forum.reply');

    Route::get('/cases', [CaseStudyController::class, 'index'])->name('cases.index');
    Route::get('/cases/{id}', [CaseStudyController::class, 'show'])->name('cases.show');

    // Gamifikasi Harian & Retensi
    Route::get('/trivia', [GamificationController::class, 'trivia'])->name('gamification.trivia');
    Route::post('/trivia', [GamificationController::class, 'submitTrivia'])->name('gamification.trivia.submit');
    Route::get('/myth-fact', [GamificationController::class, 'mythFact'])->name('gamification.myth_fact');
    Route::post('/myth-fact', [GamificationController::class, 'submitMythFact'])->name('gamification.myth_fact.submit');
    Route::get('/diary', [GamificationController::class, 'diary'])->name('gamification.diary');
    Route::post('/diary', [GamificationController::class, 'storeDiary'])->name('gamification.diary.store');

    // Dokumen Legal & Persetujuan Pengguna (Syarat & Ketentuan, Kebijakan Privasi, Informed Consent & PSP)
    Route::get('/legal-documents', [LegalDocumentController::class, 'index'])->name('legal-documents.index');
    Route::get('/legal-documents/{legalDocument}/pdf', [LegalDocumentController::class, 'streamPdf'])
        ->whereNumber('legalDocument')
        ->name('legal-documents.pdf');
    Route::post('/legal-documents/consent', [LegalDocumentController::class, 'storeConsent'])->name('legal-documents.consent.store');

    // 3. Alur Super Admin / Pengelola
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

    // 3.2 Daftar Pengguna Terdaftar (CRUD)
    Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users.index');
    Route::post('/admin/users', [AdminUserController::class, 'store'])->name('admin.users.store');
    Route::put('/admin/users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
    Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');

    // 3.3 Kelola & Unggah Modul Edukasi PDF Flipbook
    Route::get('/admin/modules/template', [AdminModuleController::class, 'downloadTemplate'])->name('admin.modules.template');
    Route::get('/admin/modules/preview-banner', [AdminModuleController::class, 'previewBannerSvg'])->name('admin.modules.banner.preview');
    Route::post('/admin/modules/import', [AdminModuleController::class, 'importExcel'])->name('admin.modules.import');
    Route::get('/admin/modules', [AdminModuleController::class, 'index'])->name('admin.modules.index');
    Route::post('/admin/modules', [AdminModuleController::class, 'store'])->name('admin.modules.store');
    Route::post('/admin/modules/{id}/banner', [AdminModuleController::class, 'updateBanner'])->name('admin.modules.banner.update');
    Route::put('/admin/modules/{id}/topics/reorder', [AdminModuleController::class, 'reorderTopics'])->name('admin.modules.topics.reorder');
    Route::post('/admin/modules/{id}/topics', [AdminModuleController::class, 'storeTopic'])->name('admin.modules.topics.store');
    Route::put('/admin/topics/{topicId}/quiz', [AdminModuleController::class, 'saveTopicQuiz'])->name('admin.topics.quiz.save');
    Route::delete('/admin/topics/{topicId}/quiz', [AdminModuleController::class, 'destroyTopicQuiz'])->name('admin.topics.quiz.destroy');
    Route::put('/admin/topics/{topicId}/video', [AdminModuleController::class, 'saveTopicVideo'])->name('admin.topics.video.save');
    Route::delete('/admin/topics/{topicId}/video', [AdminModuleController::class, 'destroyTopicVideo'])->name('admin.topics.video.destroy');
    Route::delete('/admin/topics/{topicId}/videos/{videoId}', [AdminModuleController::class, 'destroyTopicVideoItem'])->name('admin.topics.videos.destroy');
    Route::put('/admin/topics/{id}', [AdminModuleController::class, 'updateTopic'])->name('admin.topics.update');
    Route::delete('/admin/modules/{id}', [AdminModuleController::class, 'destroy'])->name('admin.modules.destroy');
    Route::delete('/admin/topics/{id}', [AdminModuleController::class, 'destroyTopic'])->name('admin.topics.destroy');

    // 3.4 Kelola Soal Pre-Test (Berdasarkan Modul) & Post-Test (Terpisah)
    Route::get('/admin/pretest-questions/template', [AdminTestQuestionController::class, 'downloadPretestTemplate'])->name('admin.pretest-questions.template');
    Route::post('/admin/pretest-questions/import', [AdminTestQuestionController::class, 'importPretest'])->name('admin.pretest-questions.import');
    Route::get('/admin/pretest-questions', [AdminTestQuestionController::class, 'indexPretest'])->name('admin.pretest-questions.index');
    Route::post('/admin/pretest-questions', [AdminTestQuestionController::class, 'storePretest'])->name('admin.pretest-questions.store');
    Route::put('/admin/pretest-questions/{id}', [AdminTestQuestionController::class, 'updatePretest'])->name('admin.pretest-questions.update');
    Route::delete('/admin/pretest-questions/{id}', [AdminTestQuestionController::class, 'destroyPretest'])->name('admin.pretest-questions.destroy');

    Route::get('/admin/posttest-questions/template', [AdminTestQuestionController::class, 'downloadPosttestTemplate'])->name('admin.posttest-questions.template');
    Route::post('/admin/posttest-questions/import', [AdminTestQuestionController::class, 'importPosttest'])->name('admin.posttest-questions.import');
    Route::get('/admin/posttest-questions', [AdminTestQuestionController::class, 'indexPosttest'])->name('admin.posttest-questions.index');
    Route::post('/admin/posttest-questions', [AdminTestQuestionController::class, 'storePosttest'])->name('admin.posttest-questions.store');
    Route::put('/admin/posttest-questions/{id}', [AdminTestQuestionController::class, 'updatePosttest'])->name('admin.posttest-questions.update');
    Route::delete('/admin/posttest-questions/{id}', [AdminTestQuestionController::class, 'destroyPosttest'])->name('admin.posttest-questions.destroy');

    // 3.5 Lembar Data Google Sheets
    Route::get('/admin/sheets', [AdminSheetController::class, 'index'])->name('admin.sheets.index');

    // 3.6 Unggah & Kelola Poster Kaspro
    Route::get('/admin/posters', [AdminPosterController::class, 'index'])->name('admin.posters.index');
    Route::post('/admin/posters', [AdminPosterController::class, 'store'])->name('admin.posters.store');
    Route::delete('/admin/posters/{id}', [AdminPosterController::class, 'destroy'])->name('admin.posters.destroy');

    // 3.7 Analisis & Lembar Jawaban Evaluasi (Pre-Test & Post-Test)
    Route::get('/admin/evaluations/export', [AdminEvaluationController::class, 'exportExcel'])->name('admin.evaluations.export');
    Route::get('/admin/evaluations', [AdminEvaluationController::class, 'index'])->name('admin.evaluations.index');
    Route::get('/admin/evaluations/{id}', [AdminEvaluationController::class, 'show'])->name('admin.evaluations.show');

    // 3.8 Kelola Rating Aplikasi
    Route::get('/admin/ratings', [AdminRatingController::class, 'index'])->name('admin.ratings.index');
    Route::put('/admin/ratings/{rating}', [AdminRatingController::class, 'update'])->name('admin.ratings.update');
    Route::delete('/admin/ratings/{rating}', [AdminRatingController::class, 'destroy'])->name('admin.ratings.destroy');

    // 3.9 Kelola Direktori Layanan (Landing Page)
    Route::get('/admin/hotlines', [AdminHotlineController::class, 'index'])->name('admin.hotlines.index');
    Route::post('/admin/hotlines', [AdminHotlineController::class, 'store'])->name('admin.hotlines.store');
    Route::put('/admin/hotlines/{hotline}', [AdminHotlineController::class, 'update'])->name('admin.hotlines.update');
    Route::delete('/admin/hotlines/{hotline}', [AdminHotlineController::class, 'destroy'])->name('admin.hotlines.destroy');

    // 3.10 Kelola Dokumen Legal & PSP (Syarat & Ketentuan, Kebijakan Privasi, Informed Consent & PSP)
    Route::get('/admin/legal-documents', [AdminLegalDocumentController::class, 'index'])->name('admin.legal-documents.index');
    Route::post('/admin/legal-documents', [AdminLegalDocumentController::class, 'store'])->name('admin.legal-documents.store');
    Route::get('/admin/legal-documents/{legalDocument}/pdf', [AdminLegalDocumentController::class, 'streamPdf'])
        ->whereNumber('legalDocument')
        ->name('admin.legal-documents.pdf');
    Route::put('/admin/legal-documents/{legalDocument}', [AdminLegalDocumentController::class, 'update'])
        ->whereNumber('legalDocument')
        ->name('admin.legal-documents.update');
    Route::delete('/admin/legal-documents/{legalDocument}', [AdminLegalDocumentController::class, 'destroy'])
        ->whereNumber('legalDocument')
        ->name('admin.legal-documents.destroy');
});
