<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\ModuleTopic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ModuleMaterialUploadTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $filename = 'materi.pdf'): UploadedFile
    {
        $minimalPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 400] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";

        return UploadedFile::fake()->createWithContent($filename, $minimalPdf);
    }

    public function test_pembuatan_modul_dan_subbab_menolak_mode_video_tanpa_pdf(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.modules.store'), [
            'module_number' => 901,
            'title' => 'Modul Tanpa PDF',
            'description' => 'Deskripsi modul',
            'estimated_time' => '10 Menit',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'topic_code' => '901.1',
            'topic_title' => 'Materi Video Saja',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => 'Tidak boleh tersimpan',
        ])->assertSessionHasErrors([
            'pdf_file' => 'Berkas PDF materi subbab pertama wajib diunggah.',
        ]);

        $this->assertDatabaseMissing('educational_modules', ['module_number' => 901]);

        $module = EducationalModule::create([
            'module_number' => 902,
            'title' => 'Modul Uji PDF',
            'description' => 'Deskripsi modul uji',
            'estimated_time' => '10 Menit',
        ]);

        $this->actingAs($admin)->post(route('admin.modules.topics.store', $module), [
            'topic_code' => '902.1',
            'title' => 'Subbab Video Saja',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertSessionHasErrors([
            'pdf_file' => 'Berkas PDF subbab wajib diunggah.',
        ]);

        $this->assertSame(0, $module->topics()->count());
        $this->assertDatabaseCount('module_topic_videos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pembuatan_dan_pembaruan_subbab_pdf_mengabaikan_field_video_lama(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('admin')->plainTextToken;

        $this->actingAs($admin)->post(route('admin.modules.store'), [
            'module_number' => 903,
            'title' => 'Modul PDF Saja',
            'description' => 'Deskripsi modul',
            'estimated_time' => '15 Menit',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'topic_code' => '903.1',
            'topic_title' => 'Materi PDF Pertama',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => 'Field lama diabaikan',
            'pdf_file' => $this->fakePdf('materi-awal.pdf'),
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $module = EducationalModule::where('module_number', 903)->firstOrFail();
        $topic = $module->topics()->sole();
        $initialPath = $topic->pdf_path;

        $this->assertNotNull($initialPath);
        $this->assertNull($topic->youtube_video_id);
        $this->assertNull($topic->material_description);
        $this->assertNull($topic->video);
        Storage::disk('local')->assertExists($initialPath);

        $this->actingAs($admin)->put(route('admin.topics.update', $topic), [
            'topic_code' => '903.1',
            'title' => 'Materi PDF Judul Baru',
            'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
            'material_description' => 'Tetap diabaikan',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $topic->refresh();
        $this->assertSame('Materi PDF Judul Baru', $topic->title);
        $this->assertSame($initialPath, $topic->pdf_path);
        $this->assertNull($topic->youtube_video_id);
        $this->assertNull($topic->material_description);
        $this->assertNull($topic->video);
        Storage::disk('local')->assertExists($initialPath);

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)->patchJson("/api/v1/admin/modules/{$module->id}/topic/{$topic->id}", [
            'title' => 'Materi PDF API PATCH',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertOk()
            ->assertJsonPath('data.topic.title', 'Materi PDF API PATCH')
            ->assertJsonPath('data.topic.video', null)
            ->assertJsonMissingPath('data.topic.youtube_video_id')
            ->assertJsonMissingPath('data.topic.material_description');

        $this->assertSame($initialPath, $topic->refresh()->pdf_path);
    }

    public function test_api_admin_wajib_unggah_pdf_dan_mahasiswa_ditolak(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $adminToken = $admin->createToken('admin')->plainTextToken;
        $studentToken = $student->createToken('student')->plainTextToken;

        $module = EducationalModule::create([
            'module_number' => 904,
            'title' => 'Modul API PDF',
            'description' => 'Deskripsi modul API',
            'estimated_time' => '10 Menit',
        ]);

        $this->postJson("/api/v1/admin/modules/{$module->id}/topics", [
            'topic_code' => '904.1',
            'title' => 'Subbab Unauth',
            'pdf_file' => $this->fakePdf('unauth.pdf'),
        ])->assertUnauthorized();

        $this->withToken($studentToken)->postJson("/api/v1/admin/modules/{$module->id}/topics", [
            'topic_code' => '904.1',
            'title' => 'Subbab Mahasiswa',
            'pdf_file' => $this->fakePdf('mhs.pdf'),
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)->postJson("/api/v1/admin/modules/{$module->id}/topics", [
            'topic_code' => '904.1',
            'title' => 'Subbab Tanpa PDF',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('pdf_file');

        $storeResponse = $this->withToken($adminToken)->postJson("/api/v1/admin/modules/{$module->id}/topics", [
            'topic_code' => '904.1',
            'title' => 'Subbab PDF Valid',
            'pdf_file' => $this->fakePdf('valid.pdf'),
        ])->assertCreated()
            ->assertJsonPath('data.topic.has_pdf', true)
            ->assertJsonPath('data.topic.video', null)
            ->assertJsonMissingPath('data.topic.youtube_video_id');

        $topicId = (int) $storeResponse->json('data.topic.id');

        $otherModule = EducationalModule::create([
            'module_number' => 905,
            'title' => 'Modul Lain',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
        ]);

        $this->withToken($adminToken)->patchJson("/api/v1/admin/modules/{$otherModule->id}/topic/{$topicId}", [
            'title' => 'Salah Modul',
        ])->assertNotFound();
    }

    public function test_subbab_lama_tanpa_pdf_hanya_menampilkan_content_html_tanpa_video_lama(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $studentToken = $student->createToken('student')->plainTextToken;

        $module = EducationalModule::create([
            'module_number' => 906,
            'title' => 'Modul Lama HTML',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => '906.1',
            'title' => 'Materi Lama',
            'content_html' => '<p>Konten HTML tetap tampil.</p>',
            'youtube_video_id' => 'v3F4QW_h32M',
            'material_description' => 'Deskripsi lama tidak tampil',
            'order_index' => 1,
        ]);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => null,
            'raw_answers' => [],
            'total_score' => 100,
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)->get(route('modules.show', $module->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Modules/Show')
                ->where('topics.0.has_pdf', false)
                ->where('topics.0.has_video', false)
                ->missing('topics.0.material_description'));

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Modules/Topic')
                ->where('hasPdfFile', false)
                ->where('topic.content_html', '<p>Konten HTML tetap tampil.</p>')
                ->missing('topic.youtube_video_id')
                ->missing('topic.material_description')
                ->where('video', null));

        $this->app['auth']->forgetGuards();

        $this->withToken($studentToken)->getJson("/api/v1/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.topics.0.video', null)
            ->assertJsonMissingPath('data.topics.0.has_video')
            ->assertJsonMissingPath('data.topics.0.youtube_video_id');

        $this->withToken($studentToken)->getJson("/api/v1/modules/{$module->id}/topic/{$topic->id}")
            ->assertOk()
            ->assertJsonPath('data.topic.video', null)
            ->assertJsonMissingPath('data.topic.youtube_video_id')
            ->assertJsonMissingPath('data.topic.youtube_embed_url')
            ->assertJsonMissingPath('data.topic.material_description');
    }
}
