<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\Rating;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SequentialLearningAndRatingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $mahasiswa;

    private EducationalModule $module1;

    private EducationalModule $module2;

    private EducationalModule $module3;

    private ModuleTopic $topic1A;

    private ModuleTopic $topic1B;

    private ModuleTopic $topic2A;

    private ModuleTopic $topic3A;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_biodata_filled' => true,
            'password' => Hash::make('password'),
        ]);

        $this->mahasiswa = User::factory()->create([
            'role' => 'mahasiswa',
            'gender' => 'P',
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'password' => Hash::make('password'),
        ]);

        $this->module1 = EducationalModule::create([
            'module_number' => 1,
            'title' => 'Modul Satu',
            'description' => 'Deskripsi modul satu.',
            'estimated_time' => '10 Menit',
        ]);
        $this->topic1A = ModuleTopic::create([
            'educational_module_id' => $this->module1->id,
            'topic_code' => '1.1',
            'title' => 'Subbab Pertama',
            'content_html' => '<p>Materi 1.1</p>',
            'order_index' => 1,
        ]);
        $this->topic1B = ModuleTopic::create([
            'educational_module_id' => $this->module1->id,
            'topic_code' => '1.2',
            'title' => 'Subbab Kedua',
            'content_html' => '<p>Materi 1.2</p>',
            'order_index' => 2,
        ]);

        $this->module2 = EducationalModule::create([
            'module_number' => 2,
            'title' => 'Modul Dua',
            'description' => 'Deskripsi modul dua.',
            'estimated_time' => '10 Menit',
        ]);
        $this->topic2A = ModuleTopic::create([
            'educational_module_id' => $this->module2->id,
            'topic_code' => '2.1',
            'title' => 'Subbab Modul Dua',
            'content_html' => '<p>Materi 2.1</p>',
            'order_index' => 1,
        ]);

        $this->module3 = EducationalModule::create([
            'module_number' => 3,
            'title' => 'Modul Tiga',
            'description' => 'Deskripsi modul tiga.',
            'estimated_time' => '10 Menit',
        ]);
        $this->topic3A = ModuleTopic::create([
            'educational_module_id' => $this->module3->id,
            'topic_code' => '3.1',
            'title' => 'Subbab Modul Tiga',
            'content_html' => '<p>Materi 3.1</p>',
            'order_index' => 1,
        ]);

        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => null,
            'question_text' => 'Soal Pre-Test Umum Satu?',
            'options' => [
                ['label' => 'A', 'text' => 'Benar'],
                ['label' => 'B', 'text' => 'Salah'],
            ],
            'correct_answer' => 'A',
        ]);
        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => null,
            'question_text' => 'Soal Pre-Test Umum Dua?',
            'options' => [
                ['label' => 'A', 'text' => 'Salah'],
                ['label' => 'B', 'text' => 'Benar'],
            ],
            'correct_answer' => 'B',
        ]);

        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'module_target' => null,
            'question_text' => 'Soal Post-Test Umum?',
            'options' => [
                ['label' => 'A', 'text' => 'Benar'],
                ['label' => 'B', 'text' => 'Salah'],
            ],
            'correct_answer' => 'A',
        ]);
    }

    public function test_alur_pretest_1x_buka_modul_berurutan_lalu_countdown_posttest_1x_via_web(): void
    {
        $this->actingAs($this->mahasiswa);

        // Sebelum pretest: semua modul terkunci
        $this->get(route('modules.show', $this->module1->id))
            ->assertRedirect(route('pretest.show'));
        $this->get(route('modules.show', $this->module2->id))
            ->assertRedirect(route('pretest.show'));

        // Route lama per modul mengarahkan ke /pretest
        $this->get(route('modules.pretest.show', $this->module1->id))
            ->assertRedirect(route('pretest.show'));

        $preQuestions = TestQuestion::preTest()->orderBy('id')->get();
        $preAnswers = [];
        foreach ($preQuestions as $q) {
            $preAnswers[$q->id] = $q->correct_answer;
        }

        // Submit pretest 1x berhasil
        $this->post(route('pretest.submit'), ['answers' => $preAnswers])
            ->assertRedirect(route('pretest.show'));

        $this->assertDatabaseHas('evaluation_responses', [
            'user_id' => $this->mahasiswa->id,
            'type' => 'pre_test',
            'module_number' => null,
            'total_score' => 100,
        ]);

        // Pre-Test hanya bisa dikerjakan 1x: GET tidak tampilkan soal, POST ditolak 403
        $this->get(route('pretest.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Pretest')
                ->where('pretestStatus.state', 'completed')
                ->where('pretestStatus.has_submitted_pretest', true)
                ->where('questions', [])
            );

        $this->post(route('pretest.submit'), ['answers' => $preAnswers])
            ->assertForbidden();

        // Setelah pretest: Modul 1 terbuka, Modul 2 & 3 masih terkunci
        $this->get(route('modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.is_locked', false)
                ->where('modules.1.is_locked', true)
                ->where('modules.1.lock_reason', 'previous_module_incomplete')
                ->where('modules.1.required_module_number', 1)
                ->where('modules.2.is_locked', true)
            );

        $this->get(route('modules.show', $this->module1->id))->assertOk();
        $this->get(route('modules.show', $this->module2->id))
            ->assertRedirect(route('modules.show', $this->module1->id));
        $this->get(route('modules.topic', [$this->module2->id, $this->topic2A->id]))
            ->assertRedirect(route('modules.show', $this->module1->id));

        // Baca hanya 1 dari 2 subbab Modul 1 -> Modul 2 masih terkunci
        $this->get(route('modules.topic', [$this->module1->id, $this->topic1A->id]))->assertOk();
        $this->get(route('modules.show', $this->module2->id))
            ->assertRedirect(route('modules.show', $this->module1->id));

        // Selesaikan subbab kedua Modul 1 -> Modul 2 terbuka, Modul 3 tetap terkunci, countdown posttest belum mulai
        $this->get(route('modules.topic', [$this->module1->id, $this->topic1B->id]))->assertOk();
        $this->get(route('modules.show', $this->module2->id))->assertOk();
        $this->get(route('modules.show', $this->module3->id))
            ->assertRedirect(route('modules.show', $this->module2->id));
        $this->assertNull($this->mahasiswa->fresh()->all_modules_completed_at);

        // Selesaikan Modul 2 -> Modul 3 terbuka, countdown posttest belum mulai
        $this->get(route('modules.topic', [$this->module2->id, $this->topic2A->id]))->assertOk();
        $this->get(route('modules.show', $this->module3->id))->assertOk();
        $this->assertNull($this->mahasiswa->fresh()->all_modules_completed_at);

        // Selesaikan Modul 3 -> seluruh modul selesai, countdown 3 hari posttest aktif
        $this->get(route('modules.topic', [$this->module3->id, $this->topic3A->id]))->assertOk();
        $this->assertNotNull($this->mahasiswa->fresh()->all_modules_completed_at);

        $this->get(route('posttest.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('gate.state', 'waiting_delay')
                ->where('gate.is_posttest_unlocked', false)
            );

        // Lewati 3 hari -> Post-Test bisa dikerjakan 1x saja
        $this->travel(3)->days();
        $this->travel(1)->minutes();

        $postQuestion = TestQuestion::postTest()->firstOrFail();
        $this->post(route('posttest.submit'), ['answers' => [$postQuestion->id => 'A']])
            ->assertRedirect(route('posttest.show'));

        $this->post(route('posttest.submit'), ['answers' => [$postQuestion->id => 'A']])
            ->assertForbidden();
    }

    public function test_api_pretest_1x_sequential_locking_dan_posttest_1x(): void
    {
        $token = $this->mahasiswa->createToken('mhs-seq')->plainTextToken;

        // Legacy per-module endpoint returns 410
        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module1->id}/pretest")
            ->assertStatus(410)
            ->assertJsonPath('reason', 'moved_to_global_pretest');

        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module1->id}/topic/{$this->topic1A->id}")
            ->assertForbidden()
            ->assertJsonPath('lock_reason', 'pretest_required');

        $questions = $this->withToken($token)
            ->getJson('/api/v1/pretest')
            ->assertOk()
            ->assertJsonPath('data.total_questions', 2)
            ->json('data.questions');

        $answers = [];
        foreach ($questions as $q) {
            $answers[$q['id']] = TestQuestion::findOrFail($q['id'])->correct_answer;
        }

        $this->withToken($token)
            ->postJson('/api/v1/pretest', ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.score', 100);

        // Pengulangan Pre-Test ditolak 403
        $this->withToken($token)
            ->getJson('/api/v1/pretest')
            ->assertForbidden()
            ->assertJsonPath('reason', 'already_completed');
        $this->withToken($token)
            ->postJson('/api/v1/pretest', ['answers' => $answers])
            ->assertForbidden()
            ->assertJsonPath('reason', 'already_completed');

        // Modul 1 terbuka, Modul 2 terkunci
        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module2->id}/topic/{$this->topic2A->id}")
            ->assertForbidden()
            ->assertJsonPath('lock_reason', 'previous_module_incomplete')
            ->assertJsonPath('required_module_number', 1);

        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module1->id}/topic/{$this->topic1A->id}")
            ->assertOk();
        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module1->id}/topic/{$this->topic1B->id}")
            ->assertOk();

        // Modul 2 sekarang terbuka, tapi countdown posttest belum mulai
        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module2->id}/topic/{$this->topic2A->id}")
            ->assertOk()
            ->assertJsonPath('data.posttest_gate.state', 'locked_incomplete');

        // Modul 3 selesai -> countdown posttest aktif
        $this->withToken($token)
            ->getJson("/api/v1/modules/{$this->module3->id}/topic/{$this->topic3A->id}")
            ->assertOk()
            ->assertJsonPath('data.posttest_gate.state', 'waiting_delay');

        $this->travel(3)->days();
        $this->travel(1)->minutes();

        $postQuestion = TestQuestion::postTest()->firstOrFail();
        $this->withToken($token)
            ->postJson('/api/v1/posttest', ['answers' => [$postQuestion->id => 'A']])
            ->assertOk();

        $this->withToken($token)
            ->postJson('/api/v1/posttest', ['answers' => [$postQuestion->id => 'A']])
            ->assertForbidden()
            ->assertJsonPath('reason', 'already_completed');
    }

    public function test_admin_dapat_mengurutkan_ulang_subbab_tanpa_mengubah_kode_subbab(): void
    {
        // Mahasiswa ditolak
        $this->actingAs($this->mahasiswa)
            ->put(route('admin.modules.topics.reorder', $this->module1->id), [
                'topic_ids' => [$this->topic1B->id, $this->topic1A->id],
            ])
            ->assertForbidden();

        // Validasi menolak ID dari modul lain
        $this->actingAs($this->admin)
            ->put(route('admin.modules.topics.reorder', $this->module1->id), [
                'topic_ids' => [$this->topic1A->id, $this->topic2A->id],
            ])
            ->assertSessionHasErrors('topic_ids');

        // Urutkan ulang via Web
        $this->actingAs($this->admin)
            ->put(route('admin.modules.topics.reorder', $this->module1->id), [
                'topic_ids' => [$this->topic1B->id, $this->topic1A->id],
            ])
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, $this->topic1B->fresh()->order_index);
        $this->assertSame('1.2', $this->topic1B->fresh()->topic_code);
        $this->assertSame(2, $this->topic1A->fresh()->order_index);
        $this->assertSame('1.1', $this->topic1A->fresh()->topic_code);

        // Mahasiswa melihat urutan baru di Modules/Show
        $this->mahasiswa->update(['pretest_completed' => true]);
        $this->actingAs($this->mahasiswa)
            ->get(route('modules.show', $this->module1->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('topics.0.id', $this->topic1B->id)
                ->where('topics.0.topic_code', '1.2')
                ->where('topics.1.id', $this->topic1A->id)
                ->where('topics.1.topic_code', '1.1')
            );

        // Urutkan kembali via API admin
        $this->app['auth']->forgetGuards();
        $adminToken = $this->admin->createToken('admin-reorder')->plainTextToken;
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/modules/{$this->module1->id}/topics/reorder", [
                'topic_ids' => [$this->topic1A->id, $this->topic1B->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.topics.0.id', $this->topic1A->id)
            ->assertJsonPath('data.topics.0.order_index', 1)
            ->assertJsonPath('data.topics.1.id', $this->topic1B->id)
            ->assertJsonPath('data.topics.1.order_index', 2);

        $mhsToken = $this->mahasiswa->createToken('mhs-reorder')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($mhsToken)
            ->putJson("/api/v1/admin/modules/{$this->module1->id}/topics/reorder", [
                'topic_ids' => [$this->topic1B->id, $this->topic1A->id],
            ])
            ->assertForbidden();
    }

    public function test_api_rating_wajib_login_menyimpan_dan_memperbarui_rating_per_pengguna(): void
    {
        $this->postJson('/api/v1/rating', ['rating' => 5])
            ->assertUnauthorized();

        $token = $this->mahasiswa->createToken('mhs-rating')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/rating', ['rating' => 4])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rating.user_id', $this->mahasiswa->id)
            ->assertJsonPath('data.rating.rating', 4);

        $this->assertDatabaseHas('ratings', [
            'user_id' => $this->mahasiswa->id,
            'rating' => 4,
        ]);

        // Kirim ulang memperbarui baris yang sama (tetap 1 baris per user)
        $this->withToken($token)
            ->postJson('/api/v1/rating', ['rating' => 5])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rating.rating', 5);

        $this->assertSame(1, Rating::where('user_id', $this->mahasiswa->id)->count());
        $this->assertSame(5, Rating::where('user_id', $this->mahasiswa->id)->value('rating'));

        // Pengguna berbeda memiliki baris rating terpisah
        $otherUser = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $otherToken = $otherUser->createToken('other-rating')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)
            ->postJson('/api/v1/rating', ['rating' => 3])
            ->assertCreated();

        $this->assertDatabaseCount('ratings', 2);
    }

    #[TestWith([0])]
    #[TestWith([6])]
    #[TestWith([3.5])]
    #[TestWith(['lima'])]
    #[TestWith([null])]
    public function test_api_rating_menolak_nilai_di_luar_rentang_atau_tidak_valid(mixed $value): void
    {
        $token = $this->mahasiswa->createToken('mhs-rating-invalid')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/rating', ['rating' => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');

        $this->assertDatabaseCount('ratings', 0);
    }

    public function test_modul_kosong_tidak_memblokir_modul_berikutnya_setelah_pretest(): void
    {
        ModuleTopic::where('educational_module_id', $this->module1->id)->delete();
        $this->mahasiswa->update(['pretest_completed' => true]);

        $this->actingAs($this->mahasiswa)
            ->get(route('modules.show', $this->module2->id))
            ->assertOk();

        // Pastikan progres modul tetap utuh
        ModuleProgress::where('user_id', $this->mahasiswa->id)->delete();
        $this->assertDatabaseCount('module_progress', 0);
    }
}
