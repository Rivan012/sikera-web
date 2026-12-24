<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImmediateEvaluationScoreDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $mahasiswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->mahasiswa = User::create([
            'name' => 'Dinda Evaluasi',
            'initials' => 'DE',
            'email' => 'dinda.evaluasi@unib.ac.id',
            'nim' => 'G1A026444',
            'role' => 'mahasiswa',
            'gender' => 'P',
            'usia' => 19,
            'agama' => 'Islam',
            'prodi' => 'Informatika',
            'fakultas' => 'Fakultas Teknik (FT)',
            'pendidikan_terakhir' => 'SMA/SMK/MA/Sederajat',
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'password' => Hash::make('password'),
        ]);
    }

    public function test_mahasiswa_langsung_melihat_nilai_pretest_dan_posttest_di_modul_dashboard_dan_api_dengan_jeda_3_hari_tetap_aktif(): void
    {
        $module1 = EducationalModule::where('module_number', 1)->firstOrFail();
        $preQuestions = TestQuestion::preTest()->orderBy('id')->get();
        $this->assertNotEmpty($preQuestions);

        $preAnswers = [];
        foreach ($preQuestions as $index => $question) {
            // Jawab benar hanya soal pertama untuk memverifikasi skor tidak selalu 100
            if ($index === 0) {
                $preAnswers[$question->id] = $question->correct_answer;
            } else {
                $wrongOption = collect($question->options)
                    ->first(fn (array $opt): bool => $opt['label'] !== $question->correct_answer);
                $preAnswers[$question->id] = $wrongOption['label'];
            }
        }

        $expectedPreScore = (int) round((1 / $preQuestions->count()) * 100);

        $this->actingAs($this->mahasiswa)
            ->followingRedirects()
            ->post(route('pretest.submit'), ['answers' => $preAnswers])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Pretest')
                ->where('pretestStatus.state', 'completed')
                ->where('pretestStatus.score', $expectedPreScore)
                ->where('justSubmittedPretest.score', $expectedPreScore)
                ->where('justSubmittedPretest.correct_count', 1)
                ->where('justSubmittedPretest.total_questions', $preQuestions->count())
            );

        // Nilai Pre-Test tampil di Detail Modul 1, Katalog Modul, dan Menu Utama Mahasiswa
        $this->actingAs($this->mahasiswa)
            ->get(route('modules.show', $module1->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Show')
                ->where('evaluationSummary.pretest_score', $expectedPreScore)
                ->where('evaluationSummary.posttest_score', null)
            );

        $this->actingAs($this->mahasiswa)
            ->get(route('modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Index')
                ->where('avgPreScore', $expectedPreScore)
                ->where('modules.0.is_locked', false)
                ->where('modules.1.is_locked', true)
            );

        $this->actingAs($this->mahasiswa)
            ->get(route('mahasiswa.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mahasiswa/Dashboard')
                ->where('hasAnyPretest', true)
                ->where('avgPreScore', $expectedPreScore)
                ->where('modules.0.is_locked', false)
                ->where('modules.1.is_locked', true)
            );

        // Selesaikan seluruh subbab -> jeda 3 hari Post-Test tetap berlaku
        foreach (ModuleTopic::all() as $topic) {
            ModuleProgress::updateOrCreate(
                ['user_id' => $this->mahasiswa->id, 'module_topic_id' => $topic->id],
                ['is_completed' => true, 'completed_at' => now()]
            );
        }

        $this->actingAs($this->mahasiswa)
            ->get('/posttest')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Posttest')
                ->where('gate.state', 'waiting_delay')
                ->where('hasAnyPretest', true)
                ->where('preScore', $expectedPreScore)
            );

        // Lewati jeda 3 hari lalu kirim Post-Test -> nilai Pre-Test & Post-Test langsung tampil bersamaan
        $this->travel(3)->days();
        $this->travel(5)->minutes();

        $postQuestions = TestQuestion::postTest()->orderBy('id')->get();
        $postAnswers = [];
        foreach ($postQuestions as $question) {
            $postAnswers[$question->id] = $question->correct_answer;
        }

        $this->actingAs($this->mahasiswa)
            ->followingRedirects()
            ->post('/posttest', ['answers' => $postAnswers])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Posttest')
                ->where('gate.state', 'completed')
                ->where('gate.latest_posttest.pre_score', $expectedPreScore)
                ->where('gate.latest_posttest.total_score', 100)
                ->where('gate.latest_posttest.n_gain_score', 1)
            );

        // Kembali ke detail modul -> ringkasan langsung menampilkan Pre-Test & Post-Test
        $this->actingAs($this->mahasiswa)
            ->get(route('modules.show', $module1->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Show')
                ->where('evaluationSummary.pretest_score', $expectedPreScore)
                ->where('evaluationSummary.posttest_score', 100)
                ->where('evaluationSummary.n_gain_score', 1)
            );

        // Verifikasi paritas API mobile
        $token = $this->mahasiswa->createToken('mhs-score')->plainTextToken;
        $this->withToken($token)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.pretest_status.score', $expectedPreScore)
            ->assertJsonPath('data.modules.0.pretest_score', $expectedPreScore)
            ->assertJsonPath('data.modules.0.posttest_score', 100);

        $this->withToken($token)
            ->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonPath('data.pretest_status.score', $expectedPreScore)
            ->assertJsonPath('data.modules.0.pretest_score', $expectedPreScore)
            ->assertJsonPath('data.modules.0.posttest_score', 100);
    }

    public function test_admin_langsung_melihat_nilai_pretest_dan_posttest_berdampingan_di_evaluasi_pengguna_dan_dashboard(): void
    {
        EvaluationResponse::create([
            'user_id' => $this->mahasiswa->id,
            'type' => 'pre_test',
            'module_number' => 1,
            'raw_answers' => ['1' => 'A'],
            'scores_per_module' => ['Modul 1' => 60],
            'total_score' => 60,
            'submitted_at' => now()->subDays(4),
        ]);

        EvaluationResponse::create([
            'user_id' => $this->mahasiswa->id,
            'type' => 'pre_test',
            'module_number' => 2,
            'raw_answers' => ['2' => 'A'],
            'scores_per_module' => ['Modul 2' => 80],
            'total_score' => 80,
            'submitted_at' => now()->subDays(4)->addMinutes(10),
        ]);

        EvaluationResponse::create([
            'user_id' => $this->mahasiswa->id,
            'type' => 'post_test',
            'module_number' => null,
            'raw_answers' => ['9' => 'A'],
            'scores_per_module' => null,
            'total_score' => 94,
            'n_gain_score' => 0.8,
            'submitted_at' => now(),
        ]);

        $this->mahasiswa->update([
            'pretest_completed' => true,
            'posttest_completed' => true,
        ]);

        // 1. Halaman Jawaban Evaluasi (/admin/evaluations)
        $this->actingAs($this->admin)
            ->get(route('admin.evaluations.index', ['q' => 'Dinda']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Evaluations/Index')
                ->where('evaluations.data.0.type', 'post_test')
                ->where('evaluations.data.0.pre_score', 70)
                ->where('evaluations.data.0.post_score', 94)
                ->where('evaluations.data.0.paired_n_gain', 0.8)
                ->where('evaluations.data.1.type', 'pre_test')
                ->where('evaluations.data.1.pre_score', 80)
                ->where('evaluations.data.1.post_score', 94)
                ->where('evaluations.data.1.paired_n_gain', 0.8)
            );

        // 2. Halaman Daftar Pengguna (/admin/users)
        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['q' => 'Dinda']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('users.0.name', 'Dinda Evaluasi')
                ->where('users.0.pretest_avg_score', 70)
                ->where('users.0.pretest_modules_count', 2)
                ->where('users.0.posttest_score', 94)
                ->where('users.0.n_gain_score', 0.8)
            );

        // 3. Dashboard Admin (/admin/dashboard)
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('recentEvaluations.0.user_name', 'Dinda Evaluasi')
                ->where('recentEvaluations.0.pre_score', 70)
                ->where('recentEvaluations.0.post_score', 94)
                ->where('recentEvaluations.0.paired_n_gain', 0.8)
            );
    }
}
