<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleTopic;
use App\Models\ModuleTopicVideo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleTopicVideoWebTest extends TestCase
{
    use RefreshDatabase;

    private int $nextModuleNumber = 800;

    public function test_admin_dapat_menambah_mengubah_dan_menghapus_lebih_dari_satu_video_materi_pdf(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [, $topic] = $this->createTopic();

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Modules/Index')
                ->where('modules.0.topics.0.video', null)
                ->where('modules.0.topics.0.videos', [])
            );

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'videos' => [
                [
                    'position' => 'start',
                    'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M?si=example',
                    'description' => '  Video pembuka materi.  ',
                ],
                [
                    'position' => 'end',
                    'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
                    'description' => '  Video penutup materi.  ',
                ],
            ],
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil ditambahkan.');

        $this->assertDatabaseCount('module_topic_videos', 2);
        $this->assertDatabaseHas('module_topic_videos', [
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'start',
            'description' => 'Video pembuka materi.',
            'order_index' => 1,
        ]);
        $this->assertDatabaseHas('module_topic_videos', [
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'e7zP-b-YnS0',
            'position' => 'end',
            'description' => 'Video penutup materi.',
            'order_index' => 2,
        ]);

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.topics.0.video.position', 'start')
                ->where('modules.0.topics.0.video.youtube_video_id', 'v3F4QW_h32M')
                ->has('modules.0.topics.0.videos', 2)
                ->where('modules.0.topics.0.videos.0.position', 'start')
                ->where('modules.0.topics.0.videos.0.youtube_video_id', 'v3F4QW_h32M')
                ->where('modules.0.topics.0.videos.0.description', 'Video pembuka materi.')
                ->where('modules.0.topics.0.videos.0.order_index', 1)
                ->where('modules.0.topics.0.videos.1.position', 'end')
                ->where('modules.0.topics.0.videos.1.youtube_video_id', 'e7zP-b-YnS0')
                ->where('modules.0.topics.0.videos.1.description', 'Video penutup materi.')
                ->where('modules.0.topics.0.videos.1.order_index', 2)
            );

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'videos' => [
                [
                    'position' => 'middle',
                    'youtube_video_id' => 'e7zP-b-YnS0',
                    'description' => '   ',
                ],
                [
                    'position' => 'middle',
                    'youtube_video_id' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
                    'description' => 'Video kedua di posisi tengah.',
                ],
                [
                    'position' => 'end',
                    'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
                    'description' => 'Video ketiga.',
                ],
            ],
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil diperbarui.');

        $savedVideos = $topic->videos()->get();
        $this->assertCount(3, $savedVideos);
        $this->assertSame(['e7zP-b-YnS0', 'dQw4w9WgXcQ', 'v3F4QW_h32M'], $savedVideos->pluck('youtube_video_id')->all());
        $this->assertSame([1, 2, 3], $savedVideos->pluck('order_index')->all());
        $this->assertNull($savedVideos[0]->description);

        $this->actingAs($admin)->delete(route('admin.topics.videos.destroy', [$topic->id, $savedVideos[0]->id]))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil dihapus.');

        $remainingVideos = $topic->videos()->get();
        $this->assertCount(2, $remainingVideos);
        $this->assertSame(['dQw4w9WgXcQ', 'v3F4QW_h32M'], $remainingVideos->pluck('youtube_video_id')->all());
        $this->assertSame([1, 2], $remainingVideos->pluck('order_index')->all());

        $this->actingAs($admin)->delete(route('admin.topics.video.destroy', $topic->id))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil dihapus.');

        $this->assertDatabaseMissing('module_topic_videos', ['module_topic_id' => $topic->id]);
    }

    public function test_admin_tetap_dapat_menyimpan_payload_video_tunggal_lama_dan_tervalidasi_batas_maksimal(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [, $topic] = $this->createTopic();

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'position' => 'middle',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M?si=legacy',
            'description' => 'Payload tunggal lama.',
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil ditambahkan.');

        $this->assertDatabaseHas('module_topic_videos', [
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'middle',
            'order_index' => 1,
        ]);

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'videos' => [],
        ])->assertSessionHasErrors('videos');

        $tooMany = [];
        for ($i = 0; $i < ModuleTopicVideo::MAX_PER_TOPIC + 1; $i++) {
            $tooMany[] = [
                'position' => 'end',
                'youtube_video_id' => 'v3F4QW_h32M',
                'description' => null,
            ];
        }

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'videos' => $tooMany,
        ])->assertSessionHasErrors('videos');

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'videos' => [
                [
                    'position' => 'start',
                    'youtube_video_id' => 'v3F4QW_h32M',
                    'description' => 'Valid',
                ],
                [
                    'position' => 'invalid',
                    'youtube_video_id' => 'https://example.com/bukan-youtube',
                    'description' => str_repeat('a', 5001),
                ],
            ],
        ])->assertSessionHasErrors([
            'videos.1.position',
            'videos.1.youtube_video_id',
            'videos.1.description',
        ]);
    }

    public function test_admin_gagal_menambahkan_video_pada_subbab_non_pdf_dan_mahasiswa_ditolak(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [, $htmlTopic] = $this->createTopic(isPdf: false);
        [, $pdfTopic] = $this->createTopic(isPdf: true);

        $this->actingAs($admin)->put(route('admin.topics.video.save', $htmlTopic->id), [
            'videos' => [
                [
                    'position' => 'start',
                    'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
                ],
            ],
        ])->assertSessionHasErrors('topic_id');

        $this->actingAs($student)->put(route('admin.topics.video.save', $pdfTopic->id), [
            'videos' => [
                [
                    'position' => 'start',
                    'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
                ],
            ],
        ])->assertForbidden();

        $this->actingAs($student)->delete(route('admin.topics.video.destroy', $pdfTopic->id))
            ->assertForbidden();

        $this->assertDatabaseCount('module_topic_videos', 0);
    }

    public function test_halaman_mahasiswa_dan_landing_mengirim_daftar_banyak_video_hanya_untuk_materi_pdf(): void
    {
        Storage::fake('local');
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic(isPdf: true);
        Storage::disk('local')->put($topic->pdf_path, 'fake pdf content');

        ModuleTopicVideo::create([
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'start',
            'description' => 'Penjelasan visual awal halaman.',
            'order_index' => 1,
        ]);

        ModuleTopicVideo::create([
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'e7zP-b-YnS0',
            'position' => 'end',
            'description' => 'Penjelasan visual akhir halaman.',
            'order_index' => 2,
        ]);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 90,
            'submitted_at' => now(),
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('modules.0.topics.0.has_video', true)
                ->where('modules.0.topics.0.video_count', 2)
            );

        $this->actingAs($student)->get(route('modules.show', $module->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Show')
                ->where('topics.0.has_pdf', true)
                ->where('topics.0.has_video', true)
                ->where('topics.0.video_count', 2)
            );

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Topic')
                ->where('video.position', 'start')
                ->where('video.youtube_video_id', 'v3F4QW_h32M')
                ->where('video.description', 'Penjelasan visual awal halaman.')
                ->has('videos', 2)
                ->where('videos.0.position', 'start')
                ->where('videos.0.youtube_video_id', 'v3F4QW_h32M')
                ->where('videos.0.order_index', 1)
                ->where('videos.1.position', 'end')
                ->where('videos.1.youtube_video_id', 'e7zP-b-YnS0')
                ->where('videos.1.description', 'Penjelasan visual akhir halaman.')
                ->where('videos.1.order_index', 2)
                ->missing('topic.youtube_video_id')
                ->missing('topic.material_description')
            );
    }

    public function test_migrasi_video_lama_dan_migrasi_multi_video_bekerja_konsisten(): void
    {
        $module = EducationalModule::create([
            'module_number' => 899,
            'title' => 'Modul Migrasi Legacy',
            'description' => 'Uji migrasi.',
            'estimated_time' => '10 Menit',
        ]);

        $pdfWithVideo = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => '899.1',
            'title' => 'PDF Dengan Video',
            'pdf_path' => 'module-topics/legacy.pdf',
            'pdf_original_name' => 'legacy.pdf',
            'youtube_video_id' => 'v3F4QW_h32M',
            'material_description' => 'Deskripsi video legacy',
            'order_index' => 1,
        ]);

        $videoOnly = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => '899.2',
            'title' => 'Video Tanpa PDF',
            'pdf_path' => null,
            'youtube_video_id' => 'e7zP-b-YnS0',
            'material_description' => 'Tidak disalin',
            'order_index' => 2,
        ]);

        $initialMigration = require database_path('migrations/2026_12_24_025558_create_module_topic_videos_table.php');
        $multiVideoMigration = require database_path('migrations/2026_12_26_024218_allow_multiple_videos_per_module_topic.php');

        try {
            Schema::dropIfExists('module_topic_videos');
            $initialMigration->up();

            $this->assertTrue(Schema::hasTable('module_topic_videos'));
            $this->assertSame(1, DB::table('module_topic_videos')->count());
            $this->assertDatabaseHas('module_topic_videos', [
                'module_topic_id' => $pdfWithVideo->id,
                'youtube_video_id' => 'v3F4QW_h32M',
                'position' => 'end',
                'description' => 'Deskripsi video legacy',
            ]);
            $this->assertDatabaseMissing('module_topic_videos', [
                'module_topic_id' => $videoOnly->id,
            ]);

            $multiVideoMigration->up();
            $this->assertTrue(Schema::hasColumn('module_topic_videos', 'order_index'));

            ModuleTopicVideo::create([
                'module_topic_id' => $pdfWithVideo->id,
                'youtube_video_id' => 'e7zP-b-YnS0',
                'position' => 'start',
                'description' => 'Video kedua setelah migrasi.',
                'order_index' => 2,
            ]);
            $this->assertSame(2, ModuleTopicVideo::where('module_topic_id', $pdfWithVideo->id)->count());

            $multiVideoMigration->down();
            $this->assertFalse(Schema::hasColumn('module_topic_videos', 'order_index'));
            $this->assertSame(1, DB::table('module_topic_videos')->where('module_topic_id', $pdfWithVideo->id)->count());
        } finally {
            if (! Schema::hasTable('module_topic_videos')) {
                $initialMigration->up();
            }
            if (! Schema::hasColumn('module_topic_videos', 'order_index')) {
                $multiVideoMigration->up();
            }
        }
    }

    /**
     * @return array{EducationalModule, ModuleTopic}
     */
    private function createTopic(bool $isPdf = true): array
    {
        $module = EducationalModule::create([
            'module_number' => $this->nextModuleNumber++,
            'title' => 'Modul Video Web',
            'description' => 'Deskripsi modul.',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => $module->module_number.'.1',
            'title' => 'Materi Video',
            'pdf_path' => $isPdf ? 'module-topics/video-'.$module->module_number.'.pdf' : null,
            'pdf_original_name' => $isPdf ? 'video.pdf' : null,
            'order_index' => 1,
        ]);

        return [$module, $topic];
    }
}
