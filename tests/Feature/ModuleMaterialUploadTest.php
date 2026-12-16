<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\EvaluationResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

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

    public function test_admin_dapat_menambah_mengubah_dan_menghapus_deskripsi_materi_video_di_web(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($admin)->post(route('admin.modules.store'), [
            'module_number' => 903,
            'title' => 'Modul Deskripsi Video',
            'description' => 'Deskripsi modul utama',
            'estimated_time' => '10 Menit',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'topic_code' => '903.1',
            'topic_title' => 'Video Dengan Deskripsi',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => "  Poin penting:\n1. Anatomi dasar\n2. Kebersihan diri  ",
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $module = EducationalModule::where('module_number', 903)->firstOrFail();
        $topic = $module->topics()->sole();

        $this->assertSame("Poin penting:\n1. Anatomi dasar\n2. Kebersihan diri", $topic->material_description);

        $this->get(route('admin.modules.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Modules/Index')
            ->where('modules', fn ($modules) => collect($modules)->contains(
                fn (array $item): bool => $item['id'] === $module->id
                    && ($item['topics'][0]['material_description'] ?? null) === "Poin penting:\n1. Anatomi dasar\n2. Kebersihan diri"
            )));

        $this->put(route('admin.topics.update', $topic), [
            'topic_code' => '903.1',
            'title' => 'Video Dengan Deskripsi Baru',
            'material_type' => 'video',
            'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
            'material_description' => 'Ringkasan materi video yang telah diperbarui.',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertSame('Ringkasan materi video yang telah diperbarui.', $topic->refresh()->material_description);

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => $module->module_number,
            'raw_answers' => [],
            'total_score' => 100,
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)->get(route('modules.show', $module->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Modules/Show')
            ->where('topics.0.material_description', 'Ringkasan materi video yang telah diperbarui.'));

        $this->actingAs($student)->get(route('modules.topic', [$module->id, $topic->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Modules/Topic')
            ->where('topic.youtube_video_id', 'e7zP-b-YnS0')
            ->where('topic.material_description', 'Ringkasan materi video yang telah diperbarui.'));

        $this->actingAs($admin)->put(route('admin.topics.update', $topic), [
            'topic_code' => '903.1',
            'title' => 'Video Tanpa Deskripsi',
            'material_type' => 'video',
            'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
            'material_description' => '   ',
        ])->assertRedirect(route('admin.modules.index'))->assertSessionHasNoErrors();

        $this->assertNull($topic->refresh()->material_description);

        $this->post(route('admin.modules.topics.store', $module), [
            'topic_code' => '903.2',
            'title' => 'Video Deskripsi Terlalu Panjang',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => str_repeat('a', 5001),
        ])->assertSessionHasErrors([
            'material_description' => 'Deskripsi materi maksimal 5.000 karakter.',
        ]);

        $this->put(route('admin.topics.update', $topic), [
            'topic_code' => '903.1',
            'title' => 'Video Diganti PDF',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => 'Akan dihapus saat pindah ke PDF',
        ])->assertSessionHasNoErrors();

        $this->put(route('admin.topics.update', $topic), [
            'topic_code' => '903.1',
            'title' => 'Sekarang PDF',
            'material_type' => 'pdf',
            'pdf_file' => UploadedFile::fake()->create('materi-pengganti.pdf', 1, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertNull($topic->refresh()->material_description);
        $this->assertNull($topic->youtube_video_id);
    }

    public function test_api_mendukung_kelola_dan_baca_deskripsi_materi_video_dengan_proteksi_admin(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);
        $adminToken = $admin->createToken('admin')->plainTextToken;
        $studentToken = $student->createToken('student')->plainTextToken;

        $this->postJson('/api/v1/modules', [
            'module_number' => 904,
            'title' => 'Modul API Unauth',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
            'topic_code' => '904.1',
            'topic_title' => 'Topik API Unauth',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
        ])->assertUnauthorized();

        $this->withToken($studentToken)->postJson('/api/v1/modules', [
            'module_number' => 904,
            'title' => 'Modul API Ditolak Mahasiswa',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
            'topic_code' => '904.1',
            'topic_title' => 'Topik Ditolak',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => 'Tidak boleh tersimpan',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $createModuleResponse = $this->withToken($adminToken)->postJson('/api/v1/modules', [
            'module_number' => 904,
            'title' => 'Modul API Video',
            'description' => 'Deskripsi modul API',
            'estimated_time' => '15 Menit',
            'banner_mode' => 'url',
            'banner_image' => '/images/banners/banner-module-1.svg',
            'topic_code' => '904.1',
            'topic_title' => 'Video Pertama API',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => 'Deskripsi awal video modul API.',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.topic.youtube_video_id', 'v3F4QW_h32M')
            ->assertJsonPath('data.topic.material_description', 'Deskripsi awal video modul API.');

        $moduleId = (int) $createModuleResponse->json('data.module.id');
        $firstTopicId = (int) $createModuleResponse->json('data.topic.id');

        $storeTopicResponse = $this->withToken($adminToken)->postJson("/api/v1/modules/{$moduleId}/topics", [
            'topic_code' => '904.2',
            'title' => 'Video Kedua API',
            'material_type' => 'video',
            'youtube_video_id' => 'https://www.youtube.com/watch?v=e7zP-b-YnS0',
            'material_description' => 'Penjelasan lanjutan subbab kedua.',
        ])->assertCreated()
            ->assertJsonPath('data.topic.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonPath('data.topic.material_description', 'Penjelasan lanjutan subbab kedua.');

        $secondTopicId = (int) $storeTopicResponse->json('data.topic.id');

        $this->withToken($adminToken)->postJson("/api/v1/modules/{$moduleId}/topics", [
            'topic_code' => '904.3',
            'title' => 'Deskripsi Terlalu Panjang',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => str_repeat('b', 5001),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('material_description');

        $this->withToken($adminToken)->patchJson("/api/v1/modules/{$moduleId}/topic/{$secondTopicId}", [
            'material_description' => 'Deskripsi video kedua diperbarui via PATCH.',
        ])->assertOk()
            ->assertJsonPath('data.topic.topic_code', '904.2')
            ->assertJsonPath('data.topic.title', 'Video Kedua API')
            ->assertJsonPath('data.topic.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonPath('data.topic.material_description', 'Deskripsi video kedua diperbarui via PATCH.');

        $otherModule = $this->module();
        $this->withToken($adminToken)->patchJson("/api/v1/modules/{$otherModule->id}/topic/{$secondTopicId}", [
            'material_description' => 'Tidak cocok modul',
        ])->assertNotFound();

        $this->app['auth']->forgetGuards();

        $this->withToken($studentToken)->patchJson("/api/v1/modules/{$moduleId}/topic/{$secondTopicId}", [
            'material_description' => 'Diubah mahasiswa',
        ])->assertForbidden();

        $this->withToken($studentToken)->deleteJson("/api/v1/modules/{$moduleId}/topic/{$secondTopicId}")
            ->assertForbidden();

        EvaluationResponse::create([
            'user_id' => $student->id,
            'type' => 'pre_test',
            'module_number' => 904,
            'raw_answers' => [],
            'total_score' => 100,
            'submitted_at' => now(),
        ]);

        $this->withToken($studentToken)->getJson("/api/v1/modules/{$moduleId}")
            ->assertOk()
            ->assertJsonPath('data.topics.0.id', $firstTopicId)
            ->assertJsonPath('data.topics.0.material_description', 'Deskripsi awal video modul API.')
            ->assertJsonPath('data.topics.1.material_description', 'Deskripsi video kedua diperbarui via PATCH.');

        $this->withToken($studentToken)->getJson("/api/v1/modules/{$moduleId}/topic/{$secondTopicId}")
            ->assertOk()
            ->assertJsonPath('data.topic.youtube_video_id', 'e7zP-b-YnS0')
            ->assertJsonPath('data.topic.youtube_embed_url', 'https://www.youtube.com/embed/e7zP-b-YnS0')
            ->assertJsonPath('data.topic.material_description', 'Deskripsi video kedua diperbarui via PATCH.');

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)->putJson("/api/v1/modules/{$moduleId}/topic/{$firstTopicId}", [
            'topic_code' => '904.1',
            'title' => 'Video Pertama API Diperbarui',
            'material_type' => 'video',
            'youtube_video_id' => 'https://youtu.be/v3F4QW_h32M',
            'material_description' => '   ',
        ])->assertOk()
            ->assertJsonPath('data.topic.title', 'Video Pertama API Diperbarui')
            ->assertJsonPath('data.topic.material_description', null);

        $this->withToken($adminToken)->deleteJson("/api/v1/modules/{$moduleId}/topic/{$secondTopicId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('module_topics', ['id' => $secondTopicId]);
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
