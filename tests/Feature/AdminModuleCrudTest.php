<?php

namespace Tests\Feature;

use App\Models\EducationalModule;
use App\Models\ModuleTopic;
use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use ZipArchive;

class AdminModuleCrudTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $mahasiswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('role', 'admin')->first() ?? User::create([
            'name' => 'Admin Tester',
            'email' => 'admin_mod_test@sikera.id',
            'role' => 'admin',
            'password' => Hash::make('password'),
            'is_biodata_filled' => true,
        ]);

        $this->mahasiswa = User::where('role', 'mahasiswa')->first() ?? User::create([
            'name' => 'Mahasiswa Tester',
            'email' => 'mhs_mod_test@sikera.id',
            'role' => 'mahasiswa',
            'password' => Hash::make('password'),
            'is_biodata_filled' => true,
        ]);
    }

    public function test_superadmin_dapat_mengunduh_template_excel_modul(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.modules.template'));

        $response->assertStatus(200);
        $response->assertHeader('content-disposition', 'attachment; filename=Format_Modul_Edukasi_SIKERA.xlsx');
    }

    public function test_mahasiswa_tidak_dapat_mengunduh_template_excel_modul(): void
    {
        $response = $this->actingAs($this->mahasiswa)->get(route('admin.modules.template'));

        $response->assertStatus(403);
    }

    public function test_superadmin_dapat_menghapus_modul_beserta_topik_dan_menjaga_bank_soal_umum(): void
    {
        // 1. Buat data modul tiruan
        $module = EducationalModule::create([
            'module_number' => 888,
            'title' => 'Modul Uji Hapus Web',
            'subtitle' => 'Sub judul modul uji',
            'description' => 'Deskripsi modul uji',
            'estimated_time' => '15 Menit',
        ]);

        // 2. Buat topik turunan
        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => 'MOD-888.1',
            'title' => 'Topik Uji Hapus',
            'content_html' => '<p>Konten uji</p>',
            'order_index' => 1,
        ]);

        // 3. Buat soal kuesioner Pre-Test umum
        $question = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => null,
            'question_text' => 'Pertanyaan uji hapus modul?',
            'options' => ['A' => 'Opsi 1', 'B' => 'Opsi 2'],
            'correct_answer' => 'A',
            'explanation' => 'Penjelasan uji',
        ]);

        // 4. Lakukan penghapusan oleh admin via Web
        $response = $this->actingAs($this->admin)->delete(route('admin.modules.destroy', $module->id));

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        // 5. Verifikasi modul & topik terhapus, sementara bank soal Pre-Test umum tetap utuh
        $this->assertDatabaseMissing('educational_modules', ['id' => $module->id]);
        $this->assertDatabaseMissing('module_topics', ['id' => $topic->id]);
        $this->assertDatabaseHas('test_questions', ['id' => $question->id]);
    }

    public function test_mahasiswa_tidak_dapat_menghapus_modul_melalui_web(): void
    {
        $module = EducationalModule::create([
            'module_number' => 889,
            'title' => 'Modul Perlindungan Mahasiswa',
            'subtitle' => 'Sub judul',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
        ]);

        $response = $this->actingAs($this->mahasiswa)->delete(route('admin.modules.destroy', $module->id));

        $response->assertStatus(403);
        $this->assertDatabaseHas('educational_modules', ['id' => $module->id]);
    }

    public function test_superadmin_dapat_menghapus_modul_melalui_rest_api(): void
    {
        $module = EducationalModule::create([
            'module_number' => 890,
            'title' => 'Modul Uji Hapus API',
            'subtitle' => 'Sub judul api',
            'description' => 'Deskripsi api',
            'estimated_time' => '10 Menit',
        ]);

        $topic = ModuleTopic::create([
            'educational_module_id' => $module->id,
            'topic_code' => 'MOD-890.1',
            'title' => 'Topik Uji API',
            'content_html' => '<p>Konten uji api</p>',
            'order_index' => 1,
        ]);

        $question = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => null,
            'question_text' => 'Pertanyaan uji API?',
            'options' => ['A' => 'Jawaban A', 'B' => 'Jawaban B'],
            'correct_answer' => 'A',
            'explanation' => 'Penjelasan api',
        ]);

        $response = $this->actingAs($this->admin)->deleteJson("/api/v1/admin/modules/{$module->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseMissing('educational_modules', ['id' => $module->id]);
        $this->assertDatabaseMissing('module_topics', ['id' => $topic->id]);
        $this->assertDatabaseHas('test_questions', ['id' => $question->id]);
    }

    public function test_mahasiswa_tidak_dapat_menghapus_modul_melalui_rest_api(): void
    {
        $module = EducationalModule::create([
            'module_number' => 891,
            'title' => 'Modul Proteksi API Mahasiswa',
            'subtitle' => 'Sub judul',
            'description' => 'Deskripsi',
            'estimated_time' => '10 Menit',
        ]);

        $response = $this->actingAs($this->mahasiswa)->deleteJson("/api/v1/admin/modules/{$module->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('educational_modules', ['id' => $module->id]);
    }

    public function test_superadmin_dapat_mengunggah_dan_mengimpor_modul_lewat_excel(): void
    {
        $templatePath = public_path('templates/format_modul_sikera.xlsx');
        $uploadedFile = new UploadedFile(
            $templatePath,
            'format_modul_sikera.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)->post(route('admin.modules.import'), [
            'excel_file' => $uploadedFile,
            'overwrite' => '1',
        ]);

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('educational_modules', [
            'module_number' => 1,
            'title' => 'Anatomi, Fisiologi, & Higienitas Reproduksi',
        ]);

        $this->assertDatabaseHas('module_topics', [
            'topic_code' => '1.1',
            'title' => 'Pengenalan Anatomi Organ Reproduksi Pria & Wanita',
        ]);

        $this->assertDatabaseHas('test_questions', [
            'question_type' => TestQuestion::TYPE_PRETEST,
            'module_target' => null,
            'correct_answer' => 'B',
        ]);
    }

    #[TestWith(['.xlsx'])]
    #[TestWith(['.tmp'])]
    public function test_impor_excel_memakai_opsi_tambahan_dan_kunci_di_luar_d(string $extension): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'sikera-module-');
        $path = $tempPath.$extension;
        rename($tempPath, $path);

        try {
            copy(public_path('templates/format_modul_sikera.xlsx'), $path);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));

            $sheetPath = 'xl/worksheets/sheet3.xml';
            $sheet = simplexml_load_string($zip->getFromName($sheetPath));
            foreach ($sheet->sheetData->row as $row) {
                $number = (int) $row['r'];
                if ($number === 4 || $number === 5) {
                    foreach (['J' => 'E', 'K' => 'F', 'L' => 'G'] as $column => $label) {
                        $cell = $row->addChild('c');
                        $cell->addAttribute('r', $column.$number);
                        $cell->addAttribute('t', 'inlineStr');
                        $cell->addChild('is')->addChild('t', ($number === 4 ? 'Pilihan Jawaban ' : 'Opsi ').$label);
                    }
                }

                if ($number === 5) {
                    foreach ($row->c as $cell) {
                        if ((string) $cell['r'] === 'H5') {
                            $cell['t'] = 'inlineStr';
                            unset($cell->v);
                            if (! isset($cell->is)) {
                                $cell->addChild('is')->addChild('t', 'G');
                            } else {
                                $cell->is->t = 'G';
                            }
                        }
                    }
                }
            }
            $zip->addFromString($sheetPath, $sheet->asXML());
            $zip->close();

            $this->actingAs($this->admin)->post(route('admin.modules.import'), [
                'excel_file' => new UploadedFile($path, 'modul.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertRedirect(route('admin.modules.index'))->assertSessionHas('success');

            $question = TestQuestion::preTest()->whereNull('module_target')->where('correct_answer', 'G')->sole();
            $this->assertSame(range('A', 'G'), array_column($question->options, 'label'));
            $this->assertSame('Opsi G', $question->options[6]['text']);
        } finally {
            unlink($path);
        }
    }

    public function test_mahasiswa_tidak_dapat_mengimpor_modul_lewat_excel(): void
    {
        $templatePath = public_path('templates/format_modul_sikera.xlsx');
        $uploadedFile = new UploadedFile(
            $templatePath,
            'format.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->mahasiswa)->post(route('admin.modules.import'), [
            'excel_file' => $uploadedFile,
        ]);

        $response->assertStatus(403);
    }

    public function test_validasi_gagal_jika_unggah_file_bukan_excel(): void
    {
        $fakeFile = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->admin)->post(route('admin.modules.import'), [
            'excel_file' => $fakeFile,
        ]);

        $response->assertSessionHasErrors('excel_file');
    }

    public function test_superadmin_dapat_mengimpor_modul_lewat_rest_api(): void
    {
        $templatePath = public_path('templates/format_modul_sikera.xlsx');
        $uploadedFile = new UploadedFile(
            $templatePath,
            'format.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/modules/import', [
            'excel_file' => $uploadedFile,
            'overwrite' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }

    public function test_mahasiswa_tidak_dapat_mengimpor_modul_lewat_rest_api(): void
    {
        $templatePath = public_path('templates/format_modul_sikera.xlsx');
        $uploadedFile = new UploadedFile(
            $templatePath,
            'format.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->mahasiswa)->postJson('/api/v1/admin/modules/import', [
            'excel_file' => $uploadedFile,
        ]);

        $response->assertStatus(403);
    }

    private function fakePdfFile(string $name = 'materi-banner.pdf'): UploadedFile
    {
        $minimalPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 400] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";

        return UploadedFile::fake()->createWithContent($name, $minimalPdf);
    }

    public function test_superadmin_dapat_membuat_modul_dengan_upload_banner_file(): void
    {
        Storage::fake('local');
        $fakeBanner = UploadedFile::fake()->image('custom_banner.png', 800, 320);

        $response = $this->actingAs($this->admin)->post(route('admin.modules.store'), [
            'module_number' => 777,
            'title' => 'Modul Uji Banner Upload',
            'subtitle' => 'Sub judul uji upload',
            'description' => 'Deskripsi modul uji',
            'banner_mode' => 'upload',
            'banner_file' => $fakeBanner,
            'estimated_time' => '10 Menit',
            'topic_title' => 'Submateri Banner Upload',
            'topic_code' => '777.1',
            'pdf_file' => $this->fakePdfFile('banner-upload.pdf'),
        ]);

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        $module = EducationalModule::where('module_number', 777)->first();
        $this->assertNotNull($module);
        $this->assertStringStartsWith('/images/banners/uploads/', $module->banner_image);

        $createdFilePath = public_path(ltrim($module->banner_image, '/'));
        if (file_exists($createdFilePath)) {
            @unlink($createdFilePath);
        }
    }

    public function test_superadmin_dapat_membuat_modul_dengan_url_path_banner_gambar(): void
    {
        Storage::fake('local');
        $bannerUrl = 'https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?w=800';

        $response = $this->actingAs($this->admin)->post(route('admin.modules.store'), [
            'module_number' => 778,
            'title' => 'Modul Uji Banner URL',
            'subtitle' => 'Sub judul uji URL',
            'description' => 'Deskripsi modul uji URL',
            'banner_mode' => 'url',
            'banner_image' => $bannerUrl,
            'estimated_time' => '15 Menit',
            'topic_title' => 'Submateri Banner URL',
            'topic_code' => '778.1',
            'pdf_file' => $this->fakePdfFile('banner-url.pdf'),
        ]);

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('educational_modules', [
            'module_number' => 778,
            'banner_image' => $bannerUrl,
        ]);
    }

    public function test_superadmin_dapat_membuat_modul_dengan_auto_generated_banner(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->admin)->post(route('admin.modules.store'), [
            'module_number' => 779,
            'title' => 'Modul Uji Banner Auto Generasi',
            'subtitle' => 'Sub judul uji auto',
            'description' => 'Deskripsi modul uji auto',
            'banner_mode' => 'auto',
            'banner_theme' => 'rose',
            'estimated_time' => '20 Menit',
            'topic_title' => 'Submateri Auto Banner',
            'topic_code' => '779.1',
            'pdf_file' => $this->fakePdfFile('banner-auto.pdf'),
        ]);

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        $module = EducationalModule::where('module_number', 779)->first();
        $this->assertNotNull($module);
        $this->assertStringStartsWith('/images/banners/generated/', $module->banner_image);
        $this->assertStringEndsWith('.svg', $module->banner_image);

        $svgFilePath = public_path(ltrim($module->banner_image, '/'));
        $this->assertFileExists($svgFilePath);

        if (file_exists($svgFilePath)) {
            @unlink($svgFilePath);
        }
    }

    public function test_superadmin_dapat_memperbarui_banner_modul_yang_ada(): void
    {
        $module = EducationalModule::create([
            'module_number' => 780,
            'title' => 'Modul Untuk Uji Update Banner',
            'subtitle' => 'Sub judul',
            'description' => 'Deskripsi',
            'banner_image' => '/images/banners/banner_lama.svg',
            'estimated_time' => '10 Menit',
        ]);

        $newBannerUrl = '/images/banners/banner_baru_kustom.png';

        $response = $this->actingAs($this->admin)->post(route('admin.modules.banner.update', $module->id), [
            'banner_mode' => 'url',
            'banner_image' => $newBannerUrl,
        ]);

        $response->assertRedirect(route('admin.modules.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('educational_modules', [
            'id' => $module->id,
            'banner_image' => $newBannerUrl,
        ]);
    }

    public function test_superadmin_dapat_melihat_preview_banner_svg(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.modules.banner.preview', [
            'number' => 12,
            'title' => 'Kesehatan Mental Remaja',
            'theme' => 'purple',
        ]));

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'image/svg+xml');
        $this->assertStringContainsString('MODUL 12', $response->getContent());
        $this->assertStringContainsString('Kesehatan Mental Remaja', $response->getContent());
    }
}
