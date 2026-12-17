<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleTopicQuizApiTest extends TestCase
{
    use RefreshDatabase;

    private int $nextModuleNumber = 999;

    public function test_admin_can_create_update_and_delete_a_pdf_quiz(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;
        [$module, $topic] = $this->createTopic();
        $url = "/api/v1/admin/modules/{$module->id}/topic/{$topic->id}/quiz";
        $payload = $this->quizPayload();

        $this->withToken($token)->putJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('data.quiz.position', 'middle')
            ->assertJsonPath('data.quiz.total_questions', 2)
            ->assertJsonPath('data.quiz.questions.0.correct_answer', 'A');

        $this->assertDatabaseHas('module_topic_quizzes', [
            'module_topic_id' => $topic->id,
            'position' => 'middle',
        ]);
        $this->assertDatabaseCount('module_topic_quiz_questions', 2);

        $this->withToken($token)->putJson($url, [
            ...$payload,
            'position' => 'end',
            'questions' => [$payload['questions'][0]],
        ])->assertOk()
            ->assertJsonPath('data.quiz.position', 'end')
            ->assertJsonPath('data.quiz.total_questions', 1);

        $this->assertDatabaseCount('module_topic_quiz_questions', 1);

        $quiz = ModuleTopicQuiz::where('module_topic_id', $topic->id)->firstOrFail();
        $quiz->attempts()->create([
            'user_id' => User::factory()->create(['role' => 'mahasiswa'])->id,
            'answers' => [],
            'correct_answers' => 0,
            'total_questions' => 1,
            'score' => 0,
            'submitted_at' => now(),
        ]);

        $this->withToken($token)->deleteJson($url)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('module_topic_quizzes', ['module_topic_id' => $topic->id]);
        $this->assertDatabaseCount('module_topic_quiz_questions', 0);
        $this->assertDatabaseCount('module_topic_quiz_attempts', 0);
    }

    public function test_student_gets_redacted_questions_and_can_retry_a_scored_quiz_after_pretest(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $token = $student->createToken('student')->plainTextToken;
        [$module, $topic] = $this->createTopic();
        $quiz = ModuleTopicQuiz::create([
            'module_topic_id' => $topic->id,
            'position' => 'middle',
        ]);
        $firstQuestion = $quiz->questions()->create([
            'question_text' => 'Pertanyaan pertama?',
            'options' => [
                ['label' => 'A', 'text' => 'Jawaban benar'],
                ['label' => 'B', 'text' => 'Jawaban lain'],
            ],
            'correct_answer' => 'A',
            'explanation' => 'Penjelasan pertama.',
            'order_index' => 1,
        ]);
        $secondQuestion = $quiz->questions()->create([
            'question_text' => 'Pertanyaan kedua?',
            'options' => [
                ['label' => 'A', 'text' => 'Jawaban lain'],
                ['label' => 'B', 'text' => 'Jawaban benar'],
            ],
            'correct_answer' => 'B',
            'order_index' => 2,
        ]);
        $quizUrl = "/api/v1/modules/{$module->id}/topic/{$topic->id}/quiz";

        $this->withToken($token)->getJson($quizUrl)
            ->assertForbidden()
            ->assertJsonPath('requires_pretest', true);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => $module->module_number,
            'raw_answers' => [],
            'total_score' => 80,
            'submitted_at' => now(),
        ]);

        $this->withToken($token)->getJson("/api/v1/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.topics.0.quiz.position', 'middle')
            ->assertJsonPath('data.topics.0.quiz.total_questions', 2);

        [$otherModule] = $this->createTopic();
        $this->withToken($token)->getJson("/api/v1/modules/{$otherModule->id}/topic/{$topic->id}/quiz")
            ->assertNotFound();

        $quizResponse = $this->withToken($token)->getJson($quizUrl)
            ->assertOk()
            ->assertJsonPath('data.quiz.position', 'middle')
            ->assertJsonPath('data.quiz.total_questions', 2);

        $this->assertArrayNotHasKey('correct_answer', $quizResponse->json('data.quiz.questions.0'));

        $answers = [
            (string) $firstQuestion->id => 'A',
            (string) $secondQuestion->id => 'A',
        ];
        $attemptUrl = "{$quizUrl}/attempts";

        $this->withToken($token)->postJson($attemptUrl, [
            'answers' => [(string) $firstQuestion->id => 'A'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('answers');

        $this->withToken($token)->postJson($attemptUrl, ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.correct_answers', 1)
            ->assertJsonPath('data.total_questions', 2)
            ->assertJsonPath('data.score', 50)
            ->assertJsonPath('data.results.0.correct_answer', 'A')
            ->assertJsonPath('data.results.1.is_correct', false);

        $this->withToken($token)->postJson($attemptUrl, ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.score', 50);

        $this->assertDatabaseCount('module_topic_quiz_attempts', 2);
        $this->assertDatabaseMissing('module_progress', [
            'user_id' => $student->id,
            'module_topic_id' => $topic->id,
        ]);
    }

    public function test_quiz_management_requires_admin_and_pdf_topics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module, $videoTopic] = $this->createTopic(isPdf: false);
        $url = "/api/v1/admin/modules/{$module->id}/topic/{$videoTopic->id}/quiz";

        $this->getJson($url)->assertUnauthorized();

        $this->withToken($student->createToken('student')->plainTextToken)
            ->putJson($url, $this->quizPayload())
            ->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->withToken($admin->createToken('admin')->plainTextToken)
            ->putJson($url, $this->quizPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');

        $this->assertDatabaseMissing('module_topic_quizzes', [
            'module_topic_id' => $videoTopic->id,
        ]);
    }

    public function test_quiz_rejects_an_answer_key_not_present_in_its_options(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic();
        $payload = $this->quizPayload();
        $payload['questions'][0]['correct_answer'] = 'C';

        $this->withToken($admin->createToken('admin')->plainTextToken)
            ->putJson("/api/v1/admin/modules/{$module->id}/topic/{$topic->id}/quiz", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('questions.0.correct_answer');

        $this->assertDatabaseMissing('module_topic_quizzes', [
            'module_topic_id' => $topic->id,
        ]);
    }

    public function test_quiz_rejects_duplicate_option_labels_within_a_question(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic();
        $payload = $this->quizPayload();
        $payload['questions'][0]['options'][1]['label'] = 'A';

        $this->withToken($admin->createToken('admin')->plainTextToken)
            ->putJson("/api/v1/admin/modules/{$module->id}/topic/{$topic->id}/quiz", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('questions.0.options');

        $this->assertDatabaseMissing('module_topic_quizzes', [
            'module_topic_id' => $topic->id,
        ]);
    }

    /**
     * @return array{EducationalModule, ModuleTopic}
     */
    private function createTopic(bool $isPdf = true): array
    {
        $module = EducationalModule::create([
            'module_number' => $this->nextModuleNumber++,
            'title' => 'Modul Kuis API',
            'description' => 'Deskripsi modul.',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => $module->module_number.'.1',
            'title' => 'Materi Kuis',
            'pdf_path' => $isPdf ? 'module-topics/materi.pdf' : null,
            'pdf_original_name' => $isPdf ? 'materi.pdf' : null,
            'order_index' => 1,
        ]);

        return [$module, $topic];
    }

    /**
     * @return array{
     *     position: string,
     *     questions: list<array{
     *         question_text: string,
     *         options: list<array{label: string, text: string}>,
     *         correct_answer: string,
     *         explanation: string
     *     }>
     * }
     */
    private function quizPayload(): array
    {
        return [
            'position' => 'middle',
            'questions' => [
                [
                    'question_text' => 'Pertanyaan pertama?',
                    'options' => [
                        ['label' => 'A', 'text' => 'Jawaban benar'],
                        ['label' => 'B', 'text' => 'Jawaban lain'],
                    ],
                    'correct_answer' => 'A',
                    'explanation' => 'Penjelasan pertama.',
                ],
                [
                    'question_text' => 'Pertanyaan kedua?',
                    'options' => [
                        ['label' => 'A', 'text' => 'Jawaban lain'],
                        ['label' => 'B', 'text' => 'Jawaban benar'],
                    ],
                    'correct_answer' => 'B',
                    'explanation' => 'Penjelasan kedua.',
                ],
            ],
        ];
    }
}
