<?php

namespace Tests\Feature;

use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LikertEvaluationQuestionsTest extends TestCase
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
            'name' => 'Nadia Skala',
            'initials' => 'NS',
            'email' => 'nadia.skala@unib.ac.id',
            'nim' => 'G1A026222',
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

    public function test_admin_dapat_membuat_mengubah_dan_beralih_format_soal_likert_dan_pilihan_ganda_via_web_dan_api(): void
    {
        $likertSixOptions = [
            ['label' => 'A', 'text' => 'Tidak Pernah', 'points' => 0],
            ['label' => 'B', 'text' => 'Sangat Jarang', 'points' => 1],
            ['label' => 'C', 'text' => 'Jarang', 'points' => 2],
            ['label' => 'D', 'text' => 'Cukup Sering', 'points' => 3],
            ['label' => 'E', 'text' => 'Sering', 'points' => 4],
            ['label' => 'F', 'text' => 'Selalu', 'points' => 5],
        ];

        $this->actingAs($this->admin)
            ->post(route('admin.pretest-questions.store'), [
                'answer_format' => 'likert',
                'question_text' => 'Seberapa rutin Anda mengganti pembalut setiap 4 sampai 6 jam saat haid?',
                'options' => $likertSixOptions,
                'explanation' => 'Skala perilaku kebersihan menstruasi 0 sampai 5.',
            ])
            ->assertRedirect(route('admin.pretest-questions.index'));

        $preQuestion = TestQuestion::preTest()
            ->where('question_text', 'Seberapa rutin Anda mengganti pembalut setiap 4 sampai 6 jam saat haid?')
            ->firstOrFail();

        $this->assertSame(TestQuestion::FORMAT_LIKERT, $preQuestion->answer_format);
        $this->assertNull($preQuestion->module_target);
        $this->assertNull($preQuestion->correct_answer);
        $this->assertSame($likertSixOptions, $preQuestion->options);

        $this->actingAs($this->admin)
            ->get(route('admin.pretest-questions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/PretestQuestions/Index')
                ->where('questions', function ($questions) use ($preQuestion): bool {
                    $found = collect($questions)->firstWhere('id', $preQuestion->id);

                    return $found !== null
                        && $found['answer_format'] === 'likert'
                        && $found['correct_answer'] === null
                        && $found['options'][0]['points'] === 0
                        && $found['options'][5]['points'] === 5;
                })
            );

        $reversedLikert = [
            ['label' => 'A', 'text' => 'Sangat Setuju', 'points' => 5],
            ['label' => 'B', 'text' => 'Setuju', 'points' => 4],
            ['label' => 'C', 'text' => 'Netral', 'points' => 3],
            ['label' => 'D', 'text' => 'Tidak Setuju', 'points' => 2],
            ['label' => 'E', 'text' => 'Sangat Tidak Setuju', 'points' => 1],
        ];

        $this->actingAs($this->admin)
            ->put(route('admin.pretest-questions.update', $preQuestion->id), [
                'answer_format' => 'likert',
                'question_text' => 'Pernyataan unfavorable kebersihan menstruasi',
                'options' => $reversedLikert,
            ])
            ->assertRedirect(route('admin.pretest-questions.index'));

        $preQuestion->refresh();
        $this->assertSame(5, $preQuestion->options[0]['points']);
        $this->assertSame(1, $preQuestion->options[4]['points']);

        $this->actingAs($this->admin)
            ->put(route('admin.pretest-questions.update', $preQuestion->id), [
                'answer_format' => 'multiple_choice',
                'question_text' => 'Diubah kembali menjadi pilihan ganda',
                'options' => [
                    ['label' => 'A', 'text' => 'Pilihan benar', 'points' => 5],
                    ['label' => 'B', 'text' => 'Pilihan salah', 'points' => 0],
                ],
                'correct_answer' => 'A',
            ])
            ->assertRedirect(route('admin.pretest-questions.index'));

        $preQuestion->refresh();
        $this->assertSame(TestQuestion::FORMAT_MULTIPLE_CHOICE, $preQuestion->answer_format);
        $this->assertSame('A', $preQuestion->correct_answer);
        $this->assertSame([
            ['label' => 'A', 'text' => 'Pilihan benar'],
            ['label' => 'B', 'text' => 'Pilihan salah'],
        ], $preQuestion->options);

        $this->actingAs($this->admin)
            ->post(route('admin.posttest-questions.store'), [
                'answer_format' => 'likert',
                'question_text' => 'Saya merasa mampu menolak tekanan pasangan dengan tegas.',
                'options' => [
                    ['label' => 'A', 'text' => 'Sangat Tidak Setuju', 'points' => 0],
                    ['label' => 'B', 'text' => 'Tidak Setuju', 'points' => 1],
                    ['label' => 'C', 'text' => 'Setuju', 'points' => 3],
                    ['label' => 'D', 'text' => 'Sangat Setuju', 'points' => 4],
                ],
            ])
            ->assertRedirect(route('admin.posttest-questions.index'));

        $postQuestion = TestQuestion::postTest()
            ->where('question_text', 'Saya merasa mampu menolak tekanan pasangan dengan tegas.')
            ->firstOrFail();

        $this->assertSame(TestQuestion::FORMAT_LIKERT, $postQuestion->answer_format);
        $this->assertNull($postQuestion->correct_answer);
        $this->assertSame(4, $postQuestion->maxPoints());

        $adminToken = $this->admin->createToken('admin-likert')->plainTextToken;

        $apiPre = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/pretest-questions', [
                'module_target' => 2,
                'answer_format' => 'likert',
                'question_text' => 'Soal API Likert Pre-Test',
                'options' => [
                    ['text' => 'Tidak Setuju', 'points' => 0],
                    ['text' => 'Cukup Setuju', 'points' => 2],
                    ['text' => 'Sangat Setuju', 'points' => 5],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.question.answer_format', 'likert')
            ->assertJsonPath('data.question.correct_answer', null)
            ->assertJsonPath('data.question.options.0.label', 'A')
            ->assertJsonPath('data.question.options.2.points', 5);

        $apiPost = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/posttest-questions', [
                'answer_format' => 'likert',
                'question_text' => 'Soal API Likert Post-Test',
                'options' => [
                    ['label' => 'A', 'text' => 'Tidak Yakin', 'points' => 1],
                    ['label' => 'B', 'text' => 'Yakin', 'points' => 4],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.question.answer_format', 'likert')
            ->assertJsonPath('data.question.options.1.points', 4);

        $this->assertModelExists(TestQuestion::findOrFail($apiPre->json('data.question.id')));
        $this->assertModelExists(TestQuestion::findOrFail($apiPost->json('data.question.id')));
    }

    public function test_validasi_soal_likert_menolak_poin_di_luar_rentang_atau_semua_nol(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.posttest-questions.store'), [
            'answer_format' => 'likert',
            'question_text' => 'Poin melebihi 5',
            'options' => [
                ['label' => 'A', 'text' => 'Rendah', 'points' => 0],
                ['label' => 'B', 'text' => 'Tinggi', 'points' => 6],
            ],
        ])->assertSessionHasErrors([
            'options.1.points' => 'Bobot poin pilihan maksimal 5.',
        ]);

        $this->post(route('admin.posttest-questions.store'), [
            'answer_format' => 'likert',
            'question_text' => 'Poin negatif',
            'options' => [
                ['label' => 'A', 'text' => 'Negatif', 'points' => -1],
                ['label' => 'B', 'text' => 'Positif', 'points' => 3],
            ],
        ])->assertSessionHasErrors([
            'options.0.points' => 'Bobot poin pilihan minimal 0.',
        ]);

        $this->post(route('admin.posttest-questions.store'), [
            'answer_format' => 'likert',
            'question_text' => 'Poin bukan bilangan bulat',
            'options' => [
                ['label' => 'A', 'text' => 'Setengah', 'points' => '2.5'],
                ['label' => 'B', 'text' => 'Penuh', 'points' => 5],
            ],
        ])->assertSessionHasErrors([
            'options.0.points' => 'Bobot poin pilihan harus berupa angka bulat 0 sampai 5.',
        ]);

        $this->post(route('admin.pretest-questions.store'), [
            'module_target' => 1,
            'answer_format' => 'likert',
            'question_text' => 'Semua opsi bernilai nol',
            'options' => [
                ['label' => 'A', 'text' => 'Opsi 1', 'points' => 0],
                ['label' => 'B', 'text' => 'Opsi 2', 'points' => 0],
            ],
        ])->assertSessionHasErrors([
            'options' => 'Minimal satu pilihan pada Skala Likert harus memiliki poin lebih dari 0.',
        ]);

        $this->post(route('admin.posttest-questions.store'), [
            'answer_format' => 'likert',
            'question_text' => 'Hanya satu opsi',
            'options' => [
                ['label' => 'A', 'text' => 'Tunggal', 'points' => 5],
            ],
        ])->assertSessionHasErrors('options');

        $this->post(route('admin.posttest-questions.store'), [
            'answer_format' => 'likert',
            'question_text' => 'Label ganda Likert',
            'options' => [
                ['label' => 'A', 'text' => 'Satu', 'points' => 1],
                ['label' => 'A', 'text' => 'Dua', 'points' => 5],
            ],
        ])->assertSessionHasErrors(['options.0.label', 'options.1.label']);

        $adminToken = $this->admin->createToken('admin-validate')->plainTextToken;
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/posttest-questions', [
                'answer_format' => 'likert',
                'question_text' => 'API semua nol',
                'options' => [
                    ['label' => 'A', 'text' => 'Nol 1', 'points' => 0],
                    ['label' => 'B', 'text' => 'Nol 2', 'points' => 0],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('options');
    }

    public function test_evaluasi_mahasiswa_menyembunyikan_poin_likert_dan_menghitung_skor_campuran_serta_ngain(): void
    {
        TestQuestion::preTest()->delete();

        $preMc = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'answer_format' => TestQuestion::FORMAT_MULTIPLE_CHOICE,
            'module_target' => null,
            'question_text' => 'Soal PG Pre-Test Umum',
            'options' => [
                ['label' => 'A', 'text' => 'Benar'],
                ['label' => 'B', 'text' => 'Salah'],
            ],
            'correct_answer' => 'A',
        ]);

        $preLikert = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'answer_format' => TestQuestion::FORMAT_LIKERT,
            'module_target' => null,
            'question_text' => 'Soal Likert Pre-Test Umum (0 sampai 5)',
            'options' => [
                ['label' => 'A', 'text' => 'Sangat Tidak Setuju', 'points' => 0],
                ['label' => 'B', 'text' => 'Tidak Setuju', 'points' => 1],
                ['label' => 'C', 'text' => 'Cukup', 'points' => 3],
                ['label' => 'D', 'text' => 'Sangat Setuju', 'points' => 5],
            ],
            'correct_answer' => null,
        ]);

        // 1. Cek halaman Pre-Test mahasiswa tidak membocorkan poin maupun correct_answer
        $this->actingAs($this->mahasiswa)
            ->get(route('pretest.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Pretest')
                ->where('questions.0.answer_format', 'multiple_choice')
                ->missing('questions.0.correct_answer')
                ->where('questions.1.answer_format', 'likert')
                ->missing('questions.1.correct_answer')
                ->missing('questions.1.options.0.points')
                ->missing('questions.1.options.3.points')
            );

        // 2. Cek API Pre-Test mahasiswa tidak membocorkan poin maupun correct_answer
        $mhsToken = $this->mahasiswa->createToken('mhs-likert')->plainTextToken;
        $this->withToken($mhsToken)
            ->getJson('/api/v1/pretest')
            ->assertOk()
            ->assertJsonPath('data.questions.1.answer_format', 'likert')
            ->assertJsonMissingPath('data.questions.1.options.0.points')
            ->assertJsonMissingPath('data.questions.0.correct_answer');

        // 3. Kirim Pre-Test via Web: PG salah (0/1 = 0.0) + Likert pilih C (3/5 = 0.6) -> avg 0.3 -> skor 30
        $this->actingAs($this->mahasiswa)
            ->post(route('pretest.submit'), [
                'answers' => [
                    $preMc->id => 'B',
                    $preLikert->id => 'C',
                ],
            ])
            ->assertRedirect(route('pretest.show'));

        $this->assertDatabaseHas('evaluation_responses', [
            'user_id' => $this->mahasiswa->id,
            'type' => 'pre_test',
            'module_number' => null,
            'total_score' => 30,
        ]);

        // 4. Siapkan Post-Test murni Likert (poin maks berbeda: 4 dan 5) + PG
        TestQuestion::postTest()->delete();
        $postMc = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => TestQuestion::FORMAT_MULTIPLE_CHOICE,
            'module_target' => null,
            'question_text' => 'Soal PG Post-Test',
            'options' => [
                ['label' => 'A', 'text' => 'Opsi Benar'],
                ['label' => 'B', 'text' => 'Opsi Salah'],
            ],
            'correct_answer' => 'A',
        ]);
        $postLikert4 = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => TestQuestion::FORMAT_LIKERT,
            'module_target' => null,
            'question_text' => 'Soal Likert Post-Test skala 1 sampai 4',
            'options' => [
                ['label' => 'A', 'text' => 'STS', 'points' => 1],
                ['label' => 'B', 'text' => 'TS', 'points' => 2],
                ['label' => 'C', 'text' => 'S', 'points' => 3],
                ['label' => 'D', 'text' => 'SS', 'points' => 4],
            ],
            'correct_answer' => null,
        ]);
        $postLikert5 = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => TestQuestion::FORMAT_LIKERT,
            'module_target' => null,
            'question_text' => 'Soal Likert Post-Test skala 0 sampai 5',
            'options' => [
                ['label' => 'A', 'text' => 'Tidak Pernah', 'points' => 0],
                ['label' => 'B', 'text' => 'Kadang', 'points' => 2],
                ['label' => 'C', 'text' => 'Selalu', 'points' => 5],
            ],
            'correct_answer' => null,
        ]);

        foreach (ModuleTopic::all() as $topic) {
            ModuleProgress::updateOrCreate(
                ['user_id' => $this->mahasiswa->id, 'module_topic_id' => $topic->id],
                ['is_completed' => true, 'completed_at' => now()]
            );
        }
        $this->mahasiswa->forceFill(['all_modules_completed_at' => now()->subDays(4)])->save();

        // Cek halaman & API Post-Test tidak membocorkan poin
        $this->actingAs($this->mahasiswa)
            ->get('/posttest')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Evaluation/Posttest')
                ->where('questions.1.answer_format', 'likert')
                ->missing('questions.1.options.3.points')
                ->missing('questions.0.correct_answer')
            );

        $this->withToken($mhsToken)
            ->getJson('/api/v1/posttest')
            ->assertOk()
            ->assertJsonPath('data.questions.2.answer_format', 'likert')
            ->assertJsonMissingPath('data.questions.2.options.2.points');

        // Kirim Post-Test via Web:
        // PG benar = 1.0, Likert4 pilih D (4/4) = 1.0, Likert5 pilih B (2/5) = 0.4
        // Avg ratio = 2.4 / 3 = 0.8 -> skor 80
        // Pre-Test = 30 -> N-Gain = (80 - 30) / (100 - 30) = 50 / 70 = 0.714
        $this->actingAs($this->mahasiswa)
            ->post('/posttest', [
                'answers' => [
                    $postMc->id => 'A',
                    $postLikert4->id => 'D',
                    $postLikert5->id => 'B',
                ],
            ])
            ->assertRedirect(route('posttest.show'));

        $postResponse = EvaluationResponse::where('user_id', $this->mahasiswa->id)
            ->where('type', 'post_test')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(80, (int) $postResponse->total_score);
        $this->assertSame(0.714, (float) $postResponse->n_gain_score);

        // Kirim ulang Post-Test ditolak (1x saja)
        $this->withToken($mhsToken)
            ->postJson('/api/v1/posttest', [
                'answers' => [
                    $postMc->id => 'A',
                    $postLikert4->id => 'D',
                    $postLikert5->id => 'B',
                ],
            ])
            ->assertForbidden()
            ->assertJsonPath('reason', 'already_completed');

        // Verifikasi submit via API Mobile oleh mahasiswa kedua menghasilkan skor & N-Gain yang sama persis (80, 0.714)
        $secondStudent = User::factory()->create([
            'role' => 'mahasiswa',
            'gender' => 'P',
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'all_modules_completed_at' => now()->subDays(4),
        ]);
        foreach (ModuleTopic::all() as $topic) {
            ModuleProgress::updateOrCreate(
                ['user_id' => $secondStudent->id, 'module_topic_id' => $topic->id],
                ['is_completed' => true, 'completed_at' => now()]
            );
        }
        $secondToken = $secondStudent->createToken('mhs-likert-2')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withToken($secondToken)
            ->postJson('/api/v1/pretest', [
                'answers' => [
                    $preMc->id => 'B',
                    $preLikert->id => 'C',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.score', 30);

        $this->withToken($secondToken)
            ->postJson('/api/v1/posttest', [
                'answers' => [
                    $postMc->id => 'A',
                    $postLikert4->id => 'D',
                    $postLikert5->id => 'B',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.posttest_score', 80)
            ->assertJsonPath('data.n_gain_score', 0.714)
            ->assertJsonPath('data.correct_answers', 2);

        // 5. Admin melihat rincian jawaban evaluasi & mengekspor Excel tanpa error
        $this->actingAs($this->admin)
            ->get(route('admin.evaluations.show', $postResponse->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Evaluations/Show')
                ->where('mcQuestionsCount', 1)
                ->where('mcCorrectCount', 1)
                ->where('likertQuestionsCount', 2)
                ->where('likertEarnedPoints', 6)
                ->where('likertMaxPoints', 9)
                ->where('questionItems.1.answer_format', 'likert')
                ->where('questionItems.1.earned_points', 4)
                ->where('questionItems.1.max_points', 4)
                ->where('questionItems.2.earned_points', 2)
                ->where('questionItems.2.max_points', 5)
            );

        $exportResp = $this->actingAs($this->admin)->get(route('admin.evaluations.export'));
        $exportResp->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $exportResp->headers->get('content-disposition'));
    }
}
