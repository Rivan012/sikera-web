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

    public function test_admin_dapat_menambah_mengubah_dan_menghapus_video_materi_pdf(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        [, $topic] = $this->createTopic();

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Modules/Index')
                ->where('modules.0.topics.0.video', null)
            );

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'position' => 'middle',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M?si=example',
            'description' => '  Ringkasan video materi.  ',
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil ditambahkan.');

        $this->assertDatabaseHas('module_topic_videos', [
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'middle',
            'description' => 'Ringkasan video materi.',
        ]);

        $this->actingAs($admin)->get(route('admin.modules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.topics.0.video.position', 'middle')
                ->where('modules.0.topics.0.video.youtube_video_id', 'v3F4QW_h32M')
                ->where('modules.0.topics.0.video.description', 'Ringkasan video materi.')
            );

        $this->actingAs($admin)->put(route('admin.topics.video.save', $topic->id), [
            'position' => 'end',
            'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
            'description' => '   ',
        ])->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil diperbarui.');

        $this->assertDatabaseHas('module_topic_videos', [
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'e7zP-b-YnS0',
            'position' => 'end',
            'description' => null,
        ]);

        $this->actingAs($admin)->delete(route('admin.topics.video.destroy', $topic->id))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('success', 'Video materi berhasil dihapus.');

        $this->assertDatabaseMissing('module_topic_videos', ['module_topic_id' => $topic->id]);
    }

    public function test_admin_gagal_menambahkan_video_pada_subbab_non_pdf_dan_mahasiswa_ditolak(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [, $htmlTopic] = $this->createTopic(isPdf: false);
        [, $pdfTopic] = $this->createTopic(isPdf: true);

        $this->actingAs($admin)->put(route('admin.topics.video.save', $htmlTopic->id), [
            'position' => 'start',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertSessionHasErrors('topic_id');

        $this->actingAs($student)->put(route('admin.topics.video.save', $pdfTopic->id), [
            'position' => 'start',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertForbidden();

        $this->actingAs($student)->delete(route('admin.topics.video.destroy', $pdfTopic->id))
            ->assertForbidden();

        $this->assertDatabaseCount('module_topic_videos', 0);
    }

    public function test_halaman_mahasiswa_mengirim_video_sebagai_prop_terpisah_hanya_untuk_materi_pdf(): void
    {
        Storage::fake('local');
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        [$module, $topic] = $this->createTopic(isPdf: true);
        Storage::disk('local')->put($topic->pdf_path, 'fake pdf content');

        ModuleTopicVideo::create([
            'module_topic_id' => $topic->id,
            'youtube_video_id' => 'v3F4QW_h32M',
            'position' => 'middle',
            'description' => 'Penjelasan visual tengah halaman.',
        ]);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 90,
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)->get(route('modules.show', $module->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Show')
                ->where('topics.0.has_pdf', true)
                ->where('topics.0.has_video', true)
            );

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Modules/Topic')
                ->where('video.position', 'middle')
                ->where('video.youtube_video_id', 'v3F4QW_h32M')
                ->where('video.description', 'Penjelasan visual tengah halaman.')
                ->missing('topic.youtube_video_id')
                ->missing('topic.material_description')
            );
    }

    public function test_migrasi_hanya_menyalin_video_lama_yang_memiliki_pdf(): void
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

        Schema::dropIfExists('module_topic_videos');
        $migration = require database_path('migrations/2026_12_24_025558_create_module_topic_videos_table.php');
        $migration->up();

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
