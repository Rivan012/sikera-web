<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\GoogleSheetSyncLog;
use App\Models\KesproFeed;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Models\ModuleTopicVideo;
use App\Models\PeriodLog;
use App\Models\TestQuestion;
use App\Models\User;
use App\Models\UserDailyActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $filename = 'materi-admin.pdf'): UploadedFile
    {
        $minimalPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 400] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";

        return UploadedFile::fake()->createWithContent($filename, $minimalPdf);
    }

    #[TestWith(['GET', '/api/v1/admin/dashboard'])]
    #[TestWith(['GET', '/api/v1/admin/users'])]
    #[TestWith(['GET', '/api/v1/admin/modules'])]
    #[TestWith(['GET', '/api/v1/admin/modules/template'])]
    #[TestWith(['GET', '/api/v1/admin/modules/preview-banner'])]
    #[TestWith(['GET', '/api/v1/admin/posters'])]
    #[TestWith(['GET', '/api/v1/admin/evaluations'])]
    #[TestWith(['GET', '/api/v1/admin/evaluations/export'])]
    #[TestWith(['GET', '/api/v1/admin/sheets'])]
    public function test_returns_401_for_unauthenticated_and_403_for_non_admin_on_admin_endpoints(
        string $method,
        string $uri,
    ): void {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $legacyUser = User::factory()->create(['role' => 'dosen_pa', 'is_biodata_filled' => true]);

        $this->json($method, $uri)->assertUnauthorized();

        $this->withToken($student->createToken('student')->plainTextToken)
            ->json($method, $uri)
            ->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->withToken($legacyUser->createToken('legacy')->plainTextToken)
            ->json($method, $uri)
            ->assertForbidden();
    }

    public function test_old_non_admin_module_write_endpoints_are_no_longer_accessible(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;
        $module = EducationalModule::create([
            'module_number' => 1,
            'title' => 'Modul Lama',
            'description' => 'Deskripsi.',
            'estimated_time' => '10 Menit',
        ]);
        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => '1.1',
            'title' => 'Subbab Lama',
            'order_index' => 1,
        ]);

        $this->withToken($token)->postJson('/api/v1/modules', [])->assertMethodNotAllowed();
        $this->withToken($token)->postJson('/api/v1/modules/import', [])->assertMethodNotAllowed();
        $this->withToken($token)->deleteJson("/api/v1/modules/{$module->id}")->assertMethodNotAllowed();
        $this->withToken($token)->postJson("/api/v1/modules/{$module->id}/topics", [])->assertNotFound();
        $this->withToken($token)->patchJson("/api/v1/modules/{$module->id}/topic/{$topic->id}", [])->assertMethodNotAllowed();
        $this->withToken($token)->deleteJson("/api/v1/modules/{$module->id}/topic/{$topic->id}")->assertMethodNotAllowed();
    }

    public function test_admin_dashboard_returns_aggregated_metrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $studentDone = User::factory()->create([
            'name' => 'Aisyah Putri',
            'nim' => 'A1A026001',
            'role' => 'mahasiswa',
            'fakultas' => 'FKIP',
            'pretest_completed' => true,
            'posttest_completed' => true,
            'is_biodata_filled' => true,
        ]);
        User::factory()->create([
            'role' => 'mahasiswa',
            'fakultas' => 'FT',
            'pretest_completed' => false,
            'posttest_completed' => false,
            'is_biodata_filled' => true,
        ]);

        EducationalModule::create([
            'module_number' => 1,
            'title' => 'Modul Satu',
            'description' => 'Deskripsi modul satu.',
            'estimated_time' => '15 Menit',
        ]);

        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'question_text' => 'Soal Pre-Test?',
            'options' => [['label' => 'A', 'text' => 'Benar'], ['label' => 'B', 'text' => 'Salah']],
            'correct_answer' => 'A',
        ]);
        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'question_text' => 'Soal Post-Test?',
            'options' => [['label' => 'A', 'text' => 'Benar'], ['label' => 'B', 'text' => 'Salah']],
            'correct_answer' => 'A',
        ]);

        EvaluationResponse::create([
            'user_id' => $studentDone->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 50,
            'submitted_at' => now()->subDays(4),
        ]);
        EvaluationResponse::create([
            'user_id' => $studentDone->id,
            'type' => 'post_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 90,
            'n_gain_score' => 0.8,
            'submitted_at' => now(),
        ]);

        PeriodLog::create([
            'user_id' => $studentDone->id,
            'start_date' => now()->toDateString(),
            'cycle_length' => 28,
            'flow_level' => 'sedang',
        ]);
        UserDailyActivity::create([
            'user_id' => $studentDone->id,
            'activity_type' => 'diary',
            'activity_date' => now()->toDateString(),
            'points_earned' => 10,
        ]);

        $response = $this->withToken($admin->createToken('admin')->plainTextToken)
            ->getJson('/api/v1/admin/dashboard');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_mahasiswa', 2)
            ->assertJsonPath('data.pretest_done', 1)
            ->assertJsonPath('data.posttest_done', 1)
            ->assertJsonPath('data.participation_rate', 50)
            ->assertJsonPath('data.avg_n_gain', 0.8)
            ->assertJsonPath('data.n_gain_category', 'Tinggi')
            ->assertJsonPath('data.avg_pre_score', 50)
            ->assertJsonPath('data.avg_post_score', 90)
            ->assertJsonPath('data.total_pretest_questions', 1)
            ->assertJsonPath('data.total_posttest_questions', 1)
            ->assertJsonPath('data.total_period_logs', 1)
            ->assertJsonPath('data.total_daily_activities', 1)
            ->assertJsonPath('data.scores_by_module.0.modul', 'Modul 1')
            ->assertJsonPath('data.fakultas_stats.0.fakultas', 'FKIP')
            ->assertJsonPath('data.recent_evaluations.0.user_name', 'Aisyah Putri');
    }

    public function test_admin_can_crud_users_and_is_blocked_from_self_delete_or_legacy_roles(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $legacyUser = User::factory()->create(['role' => 'dosen_pa', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;

        $storeResponse = $this->withToken($token)->postJson('/api/v1/admin/users', [
            'name' => 'Budi Santoso',
            'email' => 'budi@unib.ac.id',
            'nim' => 'g1a026099',
            'role' => 'mahasiswa',
            'usia' => 20,
            'gender' => 'L',
            'prodi' => 'Informatika',
            'fakultas' => 'Teknik',
            'points' => 50,
            'is_biodata_filled' => true,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $storeResponse->assertCreated()
            ->assertJsonPath('data.user.initials', 'BS')
            ->assertJsonPath('data.user.nim', 'G1A026099')
            ->assertJsonPath('data.user.role', 'mahasiswa');

        $createdId = (int) $storeResponse->json('data.user.id');
        $createdUser = User::findOrFail($createdId);
        $this->assertTrue(Hash::check('secret123', $createdUser->password));

        $this->withToken($token)->postJson('/api/v1/admin/users', [
            'name' => 'Legacy Attempt',
            'email' => 'legacy@unib.ac.id',
            'role' => 'dosen_pa',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $listResponse = $this->withToken($token)->getJson('/api/v1/admin/users?role=dosen_pa&q=Budi');
        $listResponse->assertOk()
            ->assertJsonPath('data.filters.role', 'all')
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $createdId);

        $this->withToken($token)->getJson("/api/v1/admin/users/{$legacyUser->id}")
            ->assertNotFound();

        $this->withToken($token)->getJson("/api/v1/admin/users/{$createdId}")
            ->assertOk()
            ->assertJsonPath('data.user.email', 'budi@unib.ac.id');

        $this->withToken($token)->patchJson("/api/v1/admin/users/{$createdId}", [
            'name' => 'Budi Diperbarui',
            'points' => 120,
        ])->assertOk()
            ->assertJsonPath('data.user.name', 'Budi Diperbarui')
            ->assertJsonPath('data.user.points', 120);

        $createdUser->refresh();
        $this->assertSame('Budi Diperbarui', $createdUser->name);
        $this->assertTrue(Hash::check('secret123', $createdUser->password));

        $this->withToken($token)->putJson("/api/v1/admin/users/{$createdId}", [
            'name' => 'Budi Ganti Sandi',
            'email' => 'budi.baru@unib.ac.id',
            'role' => 'admin',
            'password' => 'newpass456',
            'password_confirmation' => 'newpass456',
        ])->assertOk()
            ->assertJsonPath('data.user.role', 'admin');

        $this->assertTrue(Hash::check('newpass456', $createdUser->refresh()->password));

        $this->withToken($token)->deleteJson("/api/v1/admin/users/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.');

        $this->assertModelExists($admin);

        $this->withToken($token)->deleteJson("/api/v1/admin/users/{$createdId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertModelMissing($createdUser);
    }

    public function test_admin_can_manage_modules_banners_templates_and_topics_under_admin_prefix(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;

        $this->withToken($token)->get('/api/v1/admin/modules/template')
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Format_Modul_Edukasi_SIKERA.xlsx');

        $previewResponse = $this->withToken($token)
            ->get('/api/v1/admin/modules/preview-banner?number=5&title=Modul+Uji+SVG&theme=indigo');
        $previewResponse->assertOk()
            ->assertHeader('content-type', 'image/svg+xml');
        $this->assertStringContainsString('MODUL 05', $previewResponse->getContent());

        $storeResponse = $this->withToken($token)->postJson('/api/v1/admin/modules', [
            'module_number' => 10,
            'title' => 'Modul Baru Admin API',
            'subtitle' => 'Subjudul modul API',
            'description' => 'Deskripsi lengkap modul baru.',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'estimated_time' => '20 Menit',
            'topic_code' => '10.1',
            'topic_title' => 'Subbab Pertama PDF',
            'pdf_file' => $this->fakePdf('subbab-10-1.pdf'),
        ]);

        $storeResponse->assertCreated()
            ->assertJsonPath('data.module.module_number', 10)
            ->assertJsonPath('data.module.raw_banner_image', '/images/banners/banner-module-1.svg')
            ->assertJsonPath('data.topic.topic_code', '10.1')
            ->assertJsonPath('data.topic.has_pdf', true);

        $moduleId = (int) $storeResponse->json('data.module.id');
        $firstTopicId = (int) $storeResponse->json('data.topic.id');

        $firstTopic = ModuleTopic::findOrFail($firstTopicId);
        ModuleTopicVideo::create([
            'module_topic_id' => $firstTopic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'start',
            'description' => 'Video pengantar.',
        ]);
        $quiz = ModuleTopicQuiz::create([
            'module_topic_id' => $firstTopic->id,
            'position' => 'end',
        ]);
        $quiz->questions()->create([
            'question_text' => 'Pertanyaan kuis?',
            'options' => [['label' => 'A', 'text' => 'Benar'], ['label' => 'B', 'text' => 'Salah']],
            'correct_answer' => 'A',
            'order_index' => 1,
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/modules')
            ->assertOk()
            ->assertJsonPath('data.total_topics', 1)
            ->assertJsonPath('data.pdf_topics_count', 1)
            ->assertJsonPath('data.next_module_number', 11)
            ->assertJsonPath('data.modules.0.topics.0.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.modules.0.topics.0.quiz.questions.0.correct_answer', 'A');

        $this->withToken($token)->getJson("/api/v1/admin/modules/{$moduleId}")
            ->assertOk()
            ->assertJsonPath('data.module.id', $moduleId);

        $this->withToken($token)->postJson("/api/v1/admin/modules/{$moduleId}/banner", [
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/custom-api.png',
        ])->assertOk()
            ->assertJsonPath('data.module.raw_banner_image', '/images/banners/custom-api.png');

        $this->assertDatabaseHas('educational_modules', [
            'id' => $moduleId,
            'banner_image' => '/images/banners/custom-api.png',
        ]);

        $secondTopicResponse = $this->withToken($token)->postJson("/api/v1/admin/modules/{$moduleId}/topics", [
            'topic_code' => '10.2',
            'title' => 'Subbab Kedua',
            'pdf_file' => $this->fakePdf('subbab-10-2.pdf'),
        ])->assertCreated();

        $secondTopicId = (int) $secondTopicResponse->json('data.topic.id');
        $secondTopicPath = ModuleTopic::findOrFail($secondTopicId)->pdf_path;

        $this->withToken($token)->deleteJson("/api/v1/admin/modules/{$moduleId}/topic/{$secondTopicId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('module_topics', ['id' => $secondTopicId]);
        Storage::disk('local')->assertMissing($secondTopicPath);
    }

    public function test_admin_can_crud_posters_with_optional_image_upload(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/admin/posters', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'category', 'caption']);

        $createResponse = $this->withToken($token)->postJson('/api/v1/admin/posters', [
            'title' => 'Poster Higienitas Menstruasi',
            'category' => 'Higienitas',
            'caption' => 'Ganti pembalut setiap 4 hingga 6 jam.',
            'image_file' => UploadedFile::fake()->image('poster-1.png', 600, 800),
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.poster.title', 'Poster Higienitas Menstruasi')
            ->assertJsonPath('data.poster.share_text', 'Edukasi SIKERA UNIB');

        $posterId = (int) $createResponse->json('data.poster.id');
        $poster = KesproFeed::findOrFail($posterId);
        $firstRelativePath = substr($poster->image_path, strlen('/storage/'));
        Storage::disk('public')->assertExists($firstRelativePath);

        $this->withToken($token)->getJson('/api/v1/admin/posters')
            ->assertOk()
            ->assertJsonCount(1, 'data.posters');

        $this->withToken($token)->getJson("/api/v1/admin/posters/{$posterId}")
            ->assertOk()
            ->assertJsonPath('data.poster.id', $posterId);

        $this->withToken($token)->patchJson("/api/v1/admin/posters/{$posterId}", [
            'title' => 'Poster Higienitas Diperbarui',
            'image_file' => UploadedFile::fake()->image('poster-2.png', 600, 800),
        ])->assertOk()
            ->assertJsonPath('data.poster.title', 'Poster Higienitas Diperbarui');

        $poster->refresh();
        $secondRelativePath = substr($poster->image_path, strlen('/storage/'));
        Storage::disk('public')->assertMissing($firstRelativePath);
        Storage::disk('public')->assertExists($secondRelativePath);

        $this->withToken($token)->deleteJson("/api/v1/admin/posters/{$posterId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertModelMissing($poster);
        Storage::disk('public')->assertMissing($secondRelativePath);
    }

    public function test_admin_can_list_inspect_and_export_evaluations(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create([
            'name' => 'Aulia Rahmawati',
            'initials' => 'AR',
            'nim' => 'G1A026077',
            'role' => 'mahasiswa',
            'prodi' => 'Kedokteran',
            'fakultas' => 'FKIK',
            'is_biodata_filled' => true,
        ]);
        $token = $admin->createToken('admin')->plainTextToken;

        $mcQuestion = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => TestQuestion::FORMAT_MULTIPLE_CHOICE,
            'module_target' => null,
            'question_text' => 'Organ penghasil sel telur adalah?',
            'options' => [
                ['label' => 'A', 'text' => 'Ovarium'],
                ['label' => 'B', 'text' => 'Uterus'],
            ],
            'correct_answer' => 'A',
            'explanation' => 'Ovarium menghasilkan sel ovum.',
        ]);

        $likertQuestion = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => TestQuestion::FORMAT_LIKERT,
            'module_target' => null,
            'question_text' => 'Saya memahami cara menjaga kebersihan organ reproduksi.',
            'options' => [
                ['label' => 'A', 'text' => 'Sangat Setuju', 'points' => 4],
                ['label' => 'B', 'text' => 'Setuju', 'points' => 3],
            ],
            'correct_answer' => null,
        ]);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [$mcQuestion->id => 'B', $likertQuestion->id => 'B'],
            'total_score' => 50,
            'submitted_at' => now()->subDays(4),
        ]);

        $posttest = EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'post_test',
            'module_number' => null,
            'raw_answers' => [$mcQuestion->id => 'A', $likertQuestion->id => 'A'],
            'total_score' => 100,
            'n_gain_score' => 1.0,
            'submitted_at' => now(),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/admin/evaluations?type=post_test&module=general&q=Aulia')
            ->assertOk()
            ->assertJsonPath('data.evaluations.0.id', $posttest->id)
            ->assertJsonPath('data.evaluations.0.user.name', 'Aulia Rahmawati')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.summary.total_evaluations', 2)
            ->assertJsonPath('data.summary.total_posttests', 1)
            ->assertJsonPath('data.summary.high_gain_count', 1);

        $this->withToken($token)
            ->getJson("/api/v1/admin/evaluations/{$posttest->id}")
            ->assertOk()
            ->assertJsonPath('data.student.nim', 'G1A026077')
            ->assertJsonPath('data.evaluation.total_score', 100)
            ->assertJsonPath('data.comparison_score', 50)
            ->assertJsonPath('data.mc_questions_count', 1)
            ->assertJsonPath('data.mc_correct_count', 1)
            ->assertJsonPath('data.likert_questions_count', 1)
            ->assertJsonPath('data.likert_earned_points', 4)
            ->assertJsonPath('data.likert_max_points', 4);

        $this->withToken($token)
            ->getJson('/api/v1/admin/evaluations/999999')
            ->assertNotFound();

        $exportResponse = $this->withToken($token)
            ->get('/api/v1/admin/evaluations/export');
        $exportResponse->assertOk();
        $this->assertStringContainsString('Data_Post_Test_SIKERA_', (string) $exportResponse->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $exportResponse->headers->get('content-disposition'));
    }

    public function test_admin_sheets_returns_sync_logs_and_respondent_summary(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $completedStudent = User::factory()->create([
            'name' => 'Rina Kartika',
            'initials' => 'RK',
            'nim' => 'F1A026010',
            'role' => 'mahasiswa',
            'gender' => 'P',
            'prodi' => 'Farmasi',
            'fakultas' => 'FMIPA',
            'is_biodata_filled' => true,
        ]);
        $newStudent = User::factory()->create([
            'name' => 'Dina Sari',
            'initials' => 'DS',
            'nim' => 'F1A026011',
            'role' => 'mahasiswa',
            'gender' => 'P',
            'is_biodata_filled' => true,
        ]);

        EvaluationResponse::create([
            'user_id' => $completedStudent->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 60,
            'submitted_at' => now()->subDays(4),
        ]);
        EvaluationResponse::create([
            'user_id' => $completedStudent->id,
            'type' => 'post_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 90,
            'n_gain_score' => 0.75,
            'submitted_at' => now(),
        ]);

        GoogleSheetSyncLog::create([
            'user_id' => $completedStudent->id,
            'event_type' => 'post_test',
            'student_identifier' => 'F1A026010',
            'fakultas_prodi' => 'FMIPA / Farmasi',
            'payload_data' => ['score' => 90],
            'sync_status' => 'success',
            'sheet_range' => 'Responden!A2:M2',
            'synced_at' => now(),
        ]);

        $response = $this->withToken($admin->createToken('admin')->plainTextToken)
            ->getJson('/api/v1/admin/sheets');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_sync_count', 1)
            ->assertJsonPath('data.summary.success_sync_count', 1)
            ->assertJsonPath('data.sync_logs.0.event_type', 'post_test')
            ->assertJsonPath('data.sync_logs.0.user.nim', 'F1A026010');

        $respondenById = collect($response->json('data.responden_data'))->keyBy('user_id');

        $this->assertSame('Lengkap', $respondenById[$completedStudent->id]['status']);
        $this->assertSame(60, $respondenById[$completedStudent->id]['skor_pretest']);
        $this->assertSame(90, $respondenById[$completedStudent->id]['skor_posttest']);
        $this->assertSame(0.75, $respondenById[$completedStudent->id]['n_gain']);

        $this->assertSame('Belum Mulai', $respondenById[$newStudent->id]['status']);
        $this->assertNull($respondenById[$newStudent->id]['skor_pretest']);
        $this->assertNull($respondenById[$newStudent->id]['skor_posttest']);
    }
}
