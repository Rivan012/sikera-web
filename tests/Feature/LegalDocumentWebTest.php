<?php

namespace Tests\Feature;

use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $filename = 'dokumen.pdf'): UploadedFile
    {
        $minimalPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 400] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";

        return UploadedFile::fake()->createWithContent($filename, $minimalPdf);
    }

    public function test_halaman_admin_dan_mahasiswa_menampilkan_status_kosong_ketika_belum_ada_dokumen(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($admin)->get(route('admin.legal-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/LegalDocuments/Index')
                ->where('documents', [])
                ->where('summary.is_empty', true)
                ->where('summary.total_documents', 0)
                ->where('summary.required_documents', 3)
            );

        $this->actingAs($student)->get(route('legal-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LegalDocuments/Index')
                ->where('documents', [])
                ->where('is_empty', true)
                ->where('is_complete_documents', false)
                ->where('has_agreed_all', false)
            );
    }

    public function test_admin_dapat_melakukan_crud_dokumen_pdf_dan_mahasiswa_ditolak(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($student)->get(route('admin.legal-documents.index'))->assertForbidden();
        $this->actingAs($student)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Ditolak',
            'pdf_file' => $this->fakePdf('sk.pdf'),
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Syarat dan Ketentuan',
            'pdf_file' => UploadedFile::fake()->createWithContent('bukan-pdf.txt', 'teks biasa'),
        ])->assertSessionHasErrors('pdf_file');

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Syarat dan Ketentuan SIKERA',
            'version' => '1.0',
            'description' => 'Aturan penggunaan platform.',
            'pdf_file' => $this->fakePdf('syarat-ketentuan.pdf'),
        ])->assertRedirect(route('admin.legal-documents.index'))
            ->assertSessionHas('success');

        $document = LegalDocument::where('type', LegalDocument::TYPE_TERMS_CONDITIONS)->firstOrFail();
        $oldPath = $document->pdf_path;

        $this->assertSame('syarat-ketentuan.pdf', $document->pdf_original_name);
        Storage::disk('local')->assertExists($oldPath);

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Duplikat Jenis',
            'pdf_file' => $this->fakePdf('duplikat.pdf'),
        ])->assertSessionHasErrors('type');

        $this->actingAs($admin)->get(route('admin.legal-documents.pdf', $document->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin)->put(route('admin.legal-documents.update', $document->id), [
            'title' => 'Syarat dan Ketentuan SIKERA Revisi',
            'version' => '1.1',
            'description' => 'Pembaruan aturan penggunaan.',
            'pdf_file' => $this->fakePdf('syarat-ketentuan-v1-1.pdf'),
        ])->assertRedirect(route('admin.legal-documents.index'))
            ->assertSessionHas('success');

        $document->refresh();
        $this->assertSame('Syarat dan Ketentuan SIKERA Revisi', $document->title);
        $this->assertSame('1.1', $document->version);
        $this->assertSame('syarat-ketentuan-v1-1.pdf', $document->pdf_original_name);
        $this->assertNotSame($oldPath, $document->pdf_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($document->pdf_path);

        $newPath = $document->pdf_path;

        $this->actingAs($admin)->delete(route('admin.legal-documents.destroy', $document->id))
            ->assertRedirect(route('admin.legal-documents.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($document);
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_mahasiswa_wajib_menyetujui_ketiga_dokumen_dan_status_berubah_jika_versi_diperbarui(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Syarat dan Ketentuan',
            'version' => '1.0',
            'pdf_file' => $this->fakePdf('sk.pdf'),
        ])->assertRedirect(route('admin.legal-documents.index'));

        $this->actingAs($student)->post(route('legal-documents.consent.store'), [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => true,
            'agree_informed_consent_psp' => true,
        ])->assertSessionHasErrors('documents');

        $this->assertDatabaseCount('user_legal_consents', 0);

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_PRIVACY_POLICY,
            'title' => 'Kebijakan Privasi',
            'version' => '1.0',
            'pdf_file' => $this->fakePdf('privasi.pdf'),
        ])->assertRedirect(route('admin.legal-documents.index'));

        $this->actingAs($admin)->post(route('admin.legal-documents.store'), [
            'type' => LegalDocument::TYPE_INFORMED_CONSENT_PSP,
            'title' => 'Lembar Informed Consent dan PSP',
            'version' => '1.0',
            'pdf_file' => $this->fakePdf('ic-psp.pdf'),
        ])->assertRedirect(route('admin.legal-documents.index'));

        $this->actingAs($student)->post(route('legal-documents.consent.store'), [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => true,
            'agree_informed_consent_psp' => false,
        ])->assertSessionHasErrors('agree_informed_consent_psp');

        $this->assertDatabaseCount('user_legal_consents', 0);

        $this->actingAs($student)->post(route('legal-documents.consent.store'), [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => true,
            'agree_informed_consent_psp' => true,
        ])->assertRedirect(route('legal-documents.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('user_legal_consents', 3);

        $this->actingAs($student)->get(route('legal-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LegalDocuments/Index')
                ->where('is_empty', false)
                ->where('is_complete_documents', true)
                ->where('has_agreed_all', true)
                ->where('agreed_count', 3)
            );

        $termsDoc = LegalDocument::where('type', LegalDocument::TYPE_TERMS_CONDITIONS)->firstOrFail();

        $this->actingAs($student)->get(route('legal-documents.pdf', $termsDoc->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin)->put(route('admin.legal-documents.update', $termsDoc->id), [
            'title' => 'Syarat dan Ketentuan v2',
            'version' => '2.0',
        ])->assertRedirect(route('admin.legal-documents.index'));

        $this->actingAs($student)->get(route('legal-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('has_agreed_all', false)
                ->where('agreed_count', 2)
                ->where('documents.0.needs_reconsent', true)
                ->where('documents.0.has_agreed', false)
            );
    }
}
