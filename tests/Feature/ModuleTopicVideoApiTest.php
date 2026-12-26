<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleProgress;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleTopicVideoApiTest extends TestCase
{
    use RefreshDatabase;

    private int $nextModuleNumber = 700;

    public function test_admin_dapat_membuat_membaca_mengubah_dan_menghapus_video_pdf(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;
        [$module, $topic] = $this->createTopic();
        $url = "/api/v1/admin/modules/{$module->id}/topic/{$topic->id}/video";

        $this->withToken($token)->getJson($url)->assertNotFound();

        $this->withToken($token)->putJson($url, [
            'position' => 'middle',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M?si=test',
            'description' => '  Catatan video singkat.  ',
        ])->assertCreated()
            ->assertJsonPath('data.video.position', 'middle')
            ->assertJsonPath('data.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.video.youtube_embed_url', 'https://www.youtube.com/embed/v3F4QW_h32M')
            ->assertJsonPath('data.video.description', 'Catatan video singkat.')
            ->assertJsonCount(1, 'data.videos')
            ->assertJsonPath('data.videos.0.order_index', 1);

        $this->withToken($token)->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonCount(1, 'data.videos');

        $this->withToken($token)->putJson($url, [
            'position' => 'end',
            'youtube_video_id' => 'https://www.youtube.com/shorts/e7zP-b-YnS0',
            'description' => '   ',
        ])->assertOk()
            ->assertJsonPath('data.video.position', 'end')
            ->assertJsonPath('data.video.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonPath('data.video.description', null)
            ->assertJsonCount(1, 'data.videos');

        $this->withToken($token)->deleteJson($url)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('module_topic_videos', ['module_topic_id' => $topic->id]);
        $this->withToken($token)->deleteJson($url)->assertNotFound();
    }

    public function test_admin_dapat_mengelola_banyak_video_via_batch_put_post_dan_delete_satuan(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;
        [$module, $topic] = $this->createTopic();
        [$otherModule, $otherTopic] = $this->createTopic();

        $videosUrl = "/api/v1/admin/modules/{$module->id}/topic/{$topic->id}/videos";

        $this->withToken($token)->putJson($videosUrl, [
            'videos' => [
                [
                    'position' => 'start',
                    'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
                    'description' => '  Video pembuka.  ',
                ],
                [
                    'position' => 'end',
                    'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
                    'description' => 'Video penutup.',
                ],
            ],
        ])->assertCreated()
            ->assertJsonCount(2, 'data.videos')
            ->assertJsonPath('data.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.videos.0.order_index', 1)
            ->assertJsonPath('data.videos.0.description', 'Video pembuka.')
            ->assertJsonPath('data.videos.1.order_index', 2)
            ->assertJsonPath('data.videos.1.youtube_video_id', 'e7zP-b-YnS0');

        $appendResponse = $this->withToken($token)->postJson($videosUrl, [
            'position' => 'middle',
            'youtube_video_id' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
            'description' => 'Video tambahan ketiga.',
        ])->assertCreated()
            ->assertJsonPath('data.video.youtube_video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('data.video.order_index', 3)
            ->assertJsonCount(3, 'data.videos');

        $firstVideoId = (int) $appendResponse->json('data.videos.0.id');

        $otherVideo = ModuleTopicVideo::create([
            'module_topic_id' => $otherTopic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'start',
            'order_index' => 1,
        ]);

        $this->withToken($token)
            ->deleteJson("{$videosUrl}/{$otherVideo->id}")
            ->assertNotFound();

        $this->withToken($token)
            ->deleteJson("{$videosUrl}/{$firstVideoId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.videos')
            ->assertJsonPath('data.video.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonPath('data.videos.0.order_index', 1)
            ->assertJsonPath('data.videos.1.youtube_video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('data.videos.1.order_index', 2);

        $this->assertDatabaseHas('module_topic_videos', [
            'id' => $otherVideo->id,
            'module_topic_id' => $otherTopic->id,
        ]);

        for ($i = 0; $i < ModuleTopicVideo::MAX_PER_TOPIC - 2; $i++) {
            $this->withToken($token)->postJson($videosUrl, [
                'position' => 'end',
                'youtube_video_id' => 'v3F4QW_h32M',
            ])->assertCreated();
        }

        $this->withToken($token)->postJson($videosUrl, [
            'position' => 'end',
            'youtube_video_id' => 'v3F4QW_h32M',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('videos');

        $this->assertSame(ModuleTopicVideo::MAX_PER_TOPIC, $topic->videos()->count());
        $this->assertSame(1, $otherModule->topics()->count());
    }

    public function test_api_video_menvalidasi_input_dan_menolak_non_pdf_serta_non_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module, $htmlTopic] = $this->createTopic(isPdf: false);
        [$pdfModule, $pdfTopic] = $this->createTopic(isPdf: true);
        $htmlUrl = "/api/v1/admin/modules/{$module->id}/topic/{$htmlTopic->id}/video";
        $pdfUrl = "/api/v1/admin/modules/{$pdfModule->id}/topic/{$pdfTopic->id}/video";
        $pdfVideosUrl = "/api/v1/admin/modules/{$pdfModule->id}/topic/{$pdfTopic->id}/videos";

        $this->putJson($pdfUrl, [
            'position' => 'start',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertUnauthorized();

        $studentToken = $student->createToken('student')->plainTextToken;

        $this->withToken($studentToken)
            ->putJson($pdfUrl, [
                'position' => 'start',
                'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            ])->assertForbidden();

        $this->withToken($studentToken)
            ->postJson($pdfVideosUrl, [
                'position' => 'start',
                'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            ])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $adminToken = $admin->createToken('admin')->plainTextToken;

        $this->withToken($adminToken)->putJson($htmlUrl, [
            'position' => 'start',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');

        $this->withToken($adminToken)->postJson("/api/v1/admin/modules/{$module->id}/topic/{$htmlTopic->id}/videos", [
            'position' => 'start',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');

        $this->withToken($adminToken)->putJson($pdfUrl, [
            'position' => 'invalid',
            'youtube_video_id' => 'https://example.com/not-youtube',
            'description' => str_repeat('a', 5001),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['position', 'youtube_video_id', 'description']);

        $this->withToken($adminToken)->putJson($pdfVideosUrl, [
            'videos' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('videos');

        $this->withToken($adminToken)->putJson($pdfVideosUrl, [
            'videos' => [
                [
                    'position' => 'invalid',
                    'youtube_video_id' => 'https://example.com/not-youtube',
                    'description' => str_repeat('a', 5001),
                ],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'videos.0.position',
                'videos.0.youtube_video_id',
                'videos.0.description',
            ]);
    }

    public function test_mahasiswa_mengikuti_urutan_modul_dan_menerima_banyak_video_hanya_pada_subbab_pdf(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $token = $student->createToken('student')->plainTextToken;
        [$module1, $topic1] = $this->createTopic(isPdf: true);
        [$module2, $topic2] = $this->createTopic(isPdf: true);
        [$module3, $htmlTopic] = $this->createTopic(isPdf: false);

        ModuleTopicVideo::create([
            'module_topic_id' => $topic1->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'start',
            'description' => 'Video modul pertama bagian 1.',
            'order_index' => 1,
        ]);

        ModuleTopicVideo::create([
            'module_topic_id' => $topic1->id,
            'youtube_video_id' => 'dQw4w9WgXcQ',
            'position' => 'end',
            'description' => 'Video modul pertama bagian 2.',
            'order_index' => 2,
        ]);

        ModuleTopicVideo::create([
            'module_topic_id' => $topic2->id,
            'youtube_video_id' => 'e7zP-b-YnS0',
            'position' => 'end',
            'order_index' => 1,
        ]);

        $url1 = "/api/v1/modules/{$module1->id}/topic/{$topic1->id}/video";
        $url1Plural = "/api/v1/modules/{$module1->id}/topic/{$topic1->id}/videos";
        $url2 = "/api/v1/modules/{$module2->id}/topic/{$topic2->id}/video";

        $this->withToken($token)->getJson($url1)
            ->assertForbidden()
            ->assertJsonPath('lock_reason', 'pretest_required')
            ->assertJsonPath('requires_pretest', true);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 85,
            'submitted_at' => now(),
        ]);

        $this->withToken($token)->getJson($url1)
            ->assertOk()
            ->assertJsonPath('data.video.position', 'start')
            ->assertJsonPath('data.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.video.description', 'Video modul pertama bagian 1.')
            ->assertJsonCount(2, 'data.videos')
            ->assertJsonPath('data.videos.0.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.videos.1.youtube_video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('data.videos.1.position', 'end');

        $this->withToken($token)->getJson($url1Plural)
            ->assertOk()
            ->assertJsonCount(2, 'data.videos');

        $this->withToken($token)->getJson($url2)
            ->assertForbidden()
            ->assertJsonPath('lock_reason', 'previous_module_incomplete')
            ->assertJsonPath('required_module_id', $module1->id);

        ModuleProgress::create([
            'user_id' => $student->id,
            'module_topic_id' => $topic1->id,
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        $this->withToken($token)->getJson($url2)
            ->assertOk()
            ->assertJsonPath('data.video.position', 'end')
            ->assertJsonPath('data.video.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonCount(1, 'data.videos');

        $this->withToken($token)->getJson("/api/v1/modules/{$module1->id}/topic/{$topic2->id}/video")
            ->assertNotFound();

        ModuleProgress::create([
            'user_id' => $student->id,
            'module_topic_id' => $topic2->id,
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        $this->withToken($token)->getJson("/api/v1/modules/{$module3->id}/topic/{$htmlTopic->id}/video")
            ->assertNotFound();

        $this->withToken($token)->getJson("/api/v1/modules/{$module1->id}")
            ->assertOk()
            ->assertJsonPath('data.topics.0.video.position', 'start')
            ->assertJsonPath('data.topics.0.video.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.topics.0.video.youtube_embed_url', 'https://www.youtube.com/embed/v3F4QW_h32M')
            ->assertJsonPath('data.topics.0.video.description', 'Video modul pertama bagian 1.')
            ->assertJsonCount(2, 'data.topics.0.videos')
            ->assertJsonPath('data.topics.0.videos.1.youtube_video_id', 'dQw4w9WgXcQ');

        $this->withToken($token)->getJson("/api/v1/modules/{$module1->id}/topic/{$topic1->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.topic.videos')
            ->assertJsonPath('data.topic.videos.0.order_index', 1)
            ->assertJsonPath('data.topic.videos.1.order_index', 2);
    }

    /**
     * @return array{EducationalModule, ModuleTopic}
     */
    private function createTopic(bool $isPdf = true): array
    {
        $module = EducationalModule::create([
            'module_number' => $this->nextModuleNumber++,
            'title' => 'Modul Video API',
            'description' => 'Deskripsi modul.',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => $module->module_number.'.1',
            'title' => 'Materi Video',
            'pdf_path' => $isPdf ? 'module-topics/video-api-'.$module->module_number.'.pdf' : null,
            'pdf_original_name' => $isPdf ? 'video-api.pdf' : null,
            'order_index' => 1,
        ]);

        return [$module, $topic];
    }
}
