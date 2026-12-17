<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicQuiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleTopicQuizWebTest extends TestCase
{
    use RefreshDatabase;

    private int $nextModuleNumber = 900;

    public function test_admin_can_create_update_and_delete_a_quiz_from_the_module_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic();
        $payload = $this->quizPayload();

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Modules/Index')
                ->where('modules.0.topics.0.quiz', null)
            );

        $this->actingAs($admin)->put(route('admin.topics.quiz.save', $topic->id), $payload)
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Kuis materi berhasil dibuat.');

        $this->assertDatabaseHas('module_topic_quizzes', [
            'module_topic_id' => $topic->id,
            'position' => 'middle',
        ]);
        $this->assertDatabaseCount('module_topic_quiz_questions', 1);

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.topics.0.quiz.position', 'middle')
                ->where('modules.0.topics.0.quiz.questions.0.correct_answer', 'A')
            );

        $this->actingAs($admin)->put(route('admin.topics.quiz.save', $topic->id), [
            ...$payload,
            'position' => 'end',
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Kuis materi berhasil diperbarui.');

        $this->assertDatabaseHas('module_topic_quizzes', [
            'module_topic_id' => $topic->id,
            'position' => 'end',
        ]);

        $this->actingAs($admin)->delete(route('admin.topics.quiz.destroy', $topic->id))
            ->assertRedirect(route('admin.modules.index'));

        $this->assertDatabaseMissing('module_topic_quizzes', ['module_topic_id' => $topic->id]);
        $this->assertDatabaseCount('module_topic_quiz_questions', 0);

    }

    public function test_student_page_hides_answer_keys_and_web_submission_returns_results_without_changing_progress(): void
    {
        Storage::fake('local');
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic();
        Storage::disk('local')->put($topic->pdf_path, 'fake pdf content');

        $quiz = ModuleTopicQuiz::create([
            'module_topic_id' => $topic->id,
            'position' => 'middle',
        ]);
        $question = $quiz->questions()->create([
            'question_text' => 'Apa jawaban yang benar?',
            'options' => [
                ['label' => 'A', 'text' => 'Jawaban benar'],
                ['label' => 'B', 'text' => 'Jawaban lain'],
            ],
            'correct_answer' => 'A',
            'explanation' => 'A adalah jawaban yang tepat.',
            'order_index' => 1,
        ]);

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertRedirect(route('modules.pretest.show', $module->id));

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => $module->module_number,
            'raw_answers' => [],
            'total_score' => 80,
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Topic')
                ->where('quiz.position', 'middle')
                ->where('quiz.questions.0.question_text', 'Apa jawaban yang benar?')
                ->missing('quiz.questions.0.correct_answer')
                ->where('quizResult', null)
            );

        $progressBeforeAttempt = ModuleProgress::where('user_id', $student->id)
            ->where('module_topic_id', $topic->id)
            ->firstOrFail();
        $pointsBeforeAttempt = $student->fresh()->points;

        $this->actingAs($student)->post(route('modules.topic.quiz.submit', [$module->id, $topic->id]), [
            'answers' => [(string) $question->id => 'A'],
        ])->assertRedirect(route('modules.topic', [$module->id, $topic->id]))
            ->assertSessionHas('topic_quiz_result.score', 100);

        $this->assertDatabaseHas('module_topic_quiz_attempts', [
            'module_topic_quiz_id' => $quiz->id,
            'user_id' => $student->id,
            'score' => 100,
        ]);
        $this->assertSame($pointsBeforeAttempt, $student->fresh()->points);
        $this->assertTrue($progressBeforeAttempt->fresh()->is_completed);

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('quizResult.score', 100)
                ->where('quizResult.results.0.correct_answer', 'A')
                ->where('latestQuizAttempt.score', 100)
            );
    }

    public function test_student_cannot_manage_quizzes_through_the_web_admin_route(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [, $topic] = $this->createTopic();

        $this->actingAs($student)->put(route('admin.topics.quiz.save', $topic->id), $this->quizPayload())
            ->assertForbidden();

        $this->assertDatabaseMissing('module_topic_quizzes', ['module_topic_id' => $topic->id]);
    }

    public function test_guest_is_redirected_to_login_before_submitting_a_quiz(): void
    {
        $this->post(route('modules.topic.quiz.submit', [1, 1]), [
            'answers' => ['1' => 'A'],
        ])->assertRedirect(route('login'));
    }

    public function test_student_cannot_submit_a_quiz_for_a_topic_outside_the_selected_module(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module] = $this->createTopic();
        [, $otherTopic] = $this->createTopic();

        $this->actingAs($student)
            ->post(route('modules.topic.quiz.submit', [$module->id, $otherTopic->id]), [
                'answers' => ['1' => 'A'],
            ])->assertNotFound();

        $this->assertDatabaseCount('module_topic_quiz_attempts', 0);
    }

    /**
     * @return array{EducationalModule, ModuleTopic}
     */
    private function createTopic(): array
    {
        $module = EducationalModule::create([
            'module_number' => $this->nextModuleNumber++,
            'title' => 'Modul Kuis Web',
            'description' => 'Deskripsi modul.',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => $module->module_number.'.1',
            'title' => 'Materi Kuis',
            'pdf_path' => 'module-topics/materi-'.$module->module_number.'.pdf',
            'pdf_original_name' => 'materi.pdf',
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
                    'question_text' => 'Pertanyaan singkat?',
                    'options' => [
                        ['label' => 'A', 'text' => 'Jawaban benar'],
                        ['label' => 'B', 'text' => 'Jawaban lain'],
                    ],
                    'correct_answer' => 'A',
                    'explanation' => 'Penjelasan jawaban.',
                ],
            ],
        ];
    }
}
