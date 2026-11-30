<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\User;
use App\Services\ModuleTopicFileService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

class ModuleMaterialUploadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_dapat_membuat_modul_youtube_yang_terkunci_sampai_pretest_selesai(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($admin)->post(route('admin.modules.store'), [
            'module_number' => 901,
            'title' => 'Modul Video',
            'description' => 'Deskripsi modul video',
            'estimated_time' => '10 Menit',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'topic_code' => '901.1',
            'topic_title' => 'Materi Video',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M?si=example',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $module = EducationalModule::where('module_number', 901)->firstOrFail();
        $topic = $module->topics()->sole();
        $url = route('modules.topic', [$module->id, $topic->id]);

        $this->assertSame('v3F4QW_h32M', $topic->youtube_video_id);
        $this->assertNull($topic->pdf_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->actingAs($student)->get($url)->assertRedirect(route('modules.pretest.show', $module->id));

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => $module->module_number,
            'raw_answers' => [],
            'total_score' => 100,
            'submitted_at' => now(),
        ]);

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Modules/Topic')
            ->where('topic.youtube_video_id', 'v3F4QW_h32M')
            ->where('pdfUrl', null));
    }

    public function test_unggahan_powerpoint_dengan_media_dapat_diunduh_tanpa_perubahan_setelah_pretest(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $path = tempnam(sys_get_temp_dir(), 'sikera-pptx-');

        try {
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($path, ZipArchive::OVERWRITE));
            $archive->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/></Types>');
            $archive->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/></Relationships>');
            $archive->addFromString('ppt/presentation.xml', '<p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"/>');
            $archive->addFromString('ppt/media/media1.mp4', 'Isi media uji');
            $archive->close();

            $file = new UploadedFile($path, 'materi.pptx', ModuleTopicFileService::PPTX_CONTENT_TYPE, null, true);

            $this->actingAs($admin)->post(route('admin.modules.store'), [
                'module_number' => 903,
                'title' => 'Modul Presentasi',
                'description' => 'Deskripsi modul presentasi',
                'estimated_time' => '10 Menit',
                'banner_mode' => 'url',
                'banner_image' => '/images/banners/banner-module-1.svg',
                'topic_code' => '903.1',
                'topic_title' => 'Presentasi Subbab',
                'material_type' => 'pptx',
                'pptx_file' => $file,
            ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

            $module = EducationalModule::where('module_number', 903)->firstOrFail();
            $topic = $module->topics()->sole();
            $webUrl = route('modules.topic.pptx', [$module->id, $topic->id]);
            $apiUrl = route('api.modules.topic.pptx', [$module->id, $topic->id]);
            $disk = Storage::disk('local');
            $disk->assertExists($topic->pptx_path);
            $this->assertSame(file_get_contents($path), $disk->get($topic->pptx_path));
            $this->assertNull($topic->pdf_path);

            $this->actingAs($student)->get($webUrl)->assertRedirect(route('modules.pretest.show', $module->id));
            $this->getJson($apiUrl)->assertForbidden()->assertJsonPath('requires_pretest', true);

            EvaluationResponse::create([
                'user_id' => $student->id,
                'type' => 'pre_test',
                'module_number' => $module->module_number,
                'raw_answers' => [],
                'total_score' => 100,
                'submitted_at' => now(),
            ]);

            $this->get(route('modules.topic', [$module->id, $topic->id]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Modules/Topic')
                    ->where('pptxUrl', $webUrl)
                    ->where('pdfUrl', null));

            $this->get($webUrl)->assertDownload('presentasi-subbab.pptx')
                ->assertHeader('Content-Type', ModuleTopicFileService::PPTX_CONTENT_TYPE);
            $this->getJson("/api/v1/modules/{$module->id}/topic/{$topic->id}")
                ->assertOk()->assertJsonPath('data.topic.format', 'pptx')->assertJsonPath('data.topic.pptx_url', $apiUrl);
            $this->getJson($apiUrl)->assertDownload('presentasi-subbab.pptx');
        } finally {
            unlink($path);
        }
    }

    public function test_admin_dapat_mempertahankan_pdf_lama_atau_menggantinya_dengan_powerpoint(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $module = $this->module();
        $pdfPath = 'module-topics/materi-lama.pdf';
        $disk->put($pdfPath, 'Berkas PDF tersimpan');
        $payload = ['topic_code' => '902.1', 'title' => 'Materi Subbab'];
        $topic = $module->topics()->create([...$payload, 'order_index' => 1, 'pdf_path' => $pdfPath]);

        $this->put(route('admin.topics.update', $topic), [
            ...$payload,
            'material_type' => 'pptx',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();
        $this->assertSame($pdfPath, $topic->refresh()->pdf_path);

        $this->put(route('admin.topics.update', $topic), [
            ...$payload,
            'material_type' => 'pptx',
            'pptx_file' => UploadedFile::fake()->create('materi.pptx', 10, ModuleTopicFileService::PPTX_CONTENT_TYPE),
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertNull($topic->refresh()->pdf_path);
        $disk->assertMissing($pdfPath)->assertExists($topic->pptx_path);

        $this->delete(route('admin.topics.destroy', $topic))->assertRedirect(route('admin.modules.index'));
        $disk->assertMissing($topic->pptx_path);
    }

    public function test_unggahan_powerpoint_menolak_pdf_yang_diberi_nama_pptx(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $module = $this->module();

        $this->post(route('admin.modules.topics.store', $module), [
            'topic_code' => '902.1',
            'title' => 'Materi Subbab',
            'material_type' => 'pptx',
            'pptx_file' => UploadedFile::fake()->create('materi.pptx', 10, 'application/pdf'),
        ])->assertSessionHasErrors('pptx_file');

        $this->assertSame(0, $module->topics()->count());
    }

    public function test_admin_dapat_mengganti_pdf_dengan_youtube_dan_sebaliknya(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $module = $this->module();
        $payload = ['topic_code' => '902.1', 'title' => 'Materi Subbab'];

        $this->post(route('admin.modules.topics.store', $module), [
            ...$payload,
            'material_type' => 'pdf',
            'pdf_file' => UploadedFile::fake()->create('materi.pdf', 1, 'application/pdf'),
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $topic = $module->topics()->sole();
        $pdfPath = $topic->pdf_path;
        Storage::disk('local')->assertExists($pdfPath);

        $this->put(route('admin.topics.update', $topic), [
            ...$payload,
            'material_type' => 'video',
            'youtube_video_id' => 'https://www.youtube.com/watch?list=PLexample&v=e7zP-b-YnS0',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertSame('e7zP-b-YnS0', $topic->refresh()->youtube_video_id);
        $this->assertNull($topic->pdf_path);
        $this->assertNull($topic->pdf_original_name);
        $this->assertNull($topic->pdf_size);
        Storage::disk('local')->assertMissing($pdfPath);

        $this->put(route('admin.topics.update', $topic), [
            ...$payload,
            'material_type' => 'pdf',
        ])->assertSessionHasErrors(['pdf_file' => 'Unggah PDF untuk menggantikan video YouTube.']);
        $this->assertSame('e7zP-b-YnS0', $topic->refresh()->youtube_video_id);

        $this->put(route('admin.topics.update', $topic), [
            ...$payload,
            'material_type' => 'pdf',
            'pdf_file' => UploadedFile::fake()->create('materi-baru.pdf', 1, 'application/pdf'),
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertNull($topic->refresh()->youtube_video_id);
        Storage::disk('local')->assertExists($topic->pdf_path);
    }

    public function test_subbab_youtube_wajib_memuat_tautan_video_yang_valid_dan_tanpa_pdf(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $module = $this->module();
        $url = route('admin.modules.topics.store', $module);
        $payload = ['topic_code' => '902.1', 'title' => 'Materi Subbab', 'material_type' => 'video'];

        $this->post($url, $payload)
            ->assertSessionHasErrors(['youtube_video_id' => 'Tautan video YouTube wajib diisi.']);

        $this->post($url, [
            ...$payload,
            'youtube_video_id' => 'https://example.com/watch?v=v3F4QW_h32M',
        ])->assertSessionHasErrors(['youtube_video_id' => 'Masukkan tautan video YouTube yang valid.']);

        $this->post($url, [
            ...$payload,
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'pdf_file' => UploadedFile::fake()->create('materi.pdf', 1, 'application/pdf'),
        ])->assertSessionHasErrors(['pdf_file' => 'Pilih satu jenis materi, PDF atau Video YouTube.']);

        $this->assertSame(0, $module->topics()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post($url, [
            ...$payload,
            'youtube_video_id' => 'https://www.youtube.com/shorts/v3F4QW_h32M',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertSame('v3F4QW_h32M', $module->topics()->sole()->youtube_video_id);
    }

    private function module(): EducationalModule
    {
        return EducationalModule::create([
            'module_number' => 902,
            'title' => 'Modul Uji Materi',
            'description' => 'Deskripsi modul uji',
            'estimated_time' => '10 Menit',
        ]);
    }
}
