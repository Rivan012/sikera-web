<?php

namespace Tests\Feature;

use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegalDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $filename = 'dokumen.pdf'): UploadedFile
    {
        $minimalPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 400] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF";

        return UploadedFile::fake()->createWithContent($filename, $minimalPdf);
    }

    public function test_api_admin_crud_dokumen_legal_pdf_dan_perlindungan_akses(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->getJson('/api/v1/admin/legal-documents')->assertUnauthorized();
        $this->getJson('/api/v1/legal-documents')->assertUnauthorized();

        $studentToken = $student->createToken('student')->plainTextToken;
        $this->withToken($studentToken)->getJson('/api/v1/admin/legal-documents')->assertForbidden();
        $this->withToken($studentToken)->postJson('/api/v1/admin/legal-documents', [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Ditolak',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $adminToken = $admin->createToken('admin')->plainTextToken;

        $this->withToken($adminToken)->getJson('/api/v1/admin/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.summary.is_empty', true)
            ->assertJsonPath('data.summary.total_documents', 0)
            ->assertJsonCount(3, 'data.missing_types');

        $this->withToken($adminToken)->post('/api/v1/admin/legal-documents', [
            'type' => 'invalid_type',
            'title' => 'Salah Jenis',
            'pdf_file' => UploadedFile::fake()->createWithContent('catatan.txt', 'bukan pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'pdf_file']);

        $createResponse = $this->withToken($adminToken)->post('/api/v1/admin/legal-documents', [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Syarat dan Ketentuan',
            'version' => '1.0',
            'description' => 'Ketentuan resmi.',
            'pdf_file' => $this->fakePdf('sk-v1.pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.document.type', LegalDocument::TYPE_TERMS_CONDITIONS)
            ->assertJsonPath('data.document.version', '1.0')
            ->assertJsonPath('data.document.pdf_original_name', 'sk-v1.pdf');

        $docId = (int) $createResponse->json('data.document.id');
        $doc = LegalDocument::findOrFail($docId);
        $oldPath = $doc->pdf_path;

        $this->withToken($adminToken)->post('/api/v1/admin/legal-documents', [
            'type' => LegalDocument::TYPE_TERMS_CONDITIONS,
            'title' => 'Duplikat',
            'pdf_file' => $this->fakePdf('dup.pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->withToken($adminToken)->getJson("/api/v1/admin/legal-documents/{$docId}")
            ->assertOk()
            ->assertJsonPath('data.document.id', $docId);

        $this->withToken($adminToken)->get("/api/v1/admin/legal-documents/{$docId}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('access-control-allow-origin', '*');

        $this->withToken($adminToken)->post("/api/v1/admin/legal-documents/{$docId}", [
            '_method' => 'PATCH',
            'title' => 'Syarat dan Ketentuan Revisi',
            'version' => '1.2',
            'pdf_file' => $this->fakePdf('sk-v1-2.pdf'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.document.title', 'Syarat dan Ketentuan Revisi')
            ->assertJsonPath('data.document.version', '1.2')
            ->assertJsonPath('data.document.pdf_original_name', 'sk-v1-2.pdf');

        $doc->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($doc->pdf_path);

        $updatedPath = $doc->pdf_path;

        $this->withToken($adminToken)->deleteJson("/api/v1/admin/legal-documents/{$docId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('legal_documents', ['id' => $docId]);
        Storage::disk('local')->assertMissing($updatedPath);
    }

    public function test_api_user_hanya_get_dan_post_persetujuan_wajib_ketiga_dokumen(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $adminToken = $admin->createToken('admin')->plainTextToken;
        $studentToken = $student->createToken('student')->plainTextToken;

        $this->withToken($studentToken)->getJson('/api/v1/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.is_empty', true)
            ->assertJsonPath('data.is_complete_documents', false)
            ->assertJsonPath('data.has_agreed_all', false);

        $this->withToken($studentToken)->postJson('/api/v1/legal-documents/consent', [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => true,
            'agree_informed_consent_psp' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('documents');

        $this->app['auth']->forgetGuards();

        foreach ([
            [LegalDocument::TYPE_TERMS_CONDITIONS, 'Syarat dan Ketentuan', 'sk.pdf'],
            [LegalDocument::TYPE_PRIVACY_POLICY, 'Kebijakan Privasi', 'privasi.pdf'],
            [LegalDocument::TYPE_INFORMED_CONSENT_PSP, 'Lembar Informed Consent dan PSP', 'ic-psp.pdf'],
        ] as [$type, $title, $file]) {
            $this->withToken($adminToken)->post('/api/v1/admin/legal-documents', [
                'type' => $type,
                'title' => $title,
                'version' => '1.0',
                'pdf_file' => $this->fakePdf($file),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $this->app['auth']->forgetGuards();

        $this->withToken($studentToken)->getJson('/api/v1/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.is_empty', false)
            ->assertJsonPath('data.is_complete_documents', true)
            ->assertJsonPath('data.has_agreed_all', false)
            ->assertJsonPath('data.agreed_count', 0)
            ->assertJsonCount(3, 'data.documents')
            ->assertJsonPath('data.documents.0.type', LegalDocument::TYPE_TERMS_CONDITIONS)
            ->assertJsonPath('data.documents.1.type', LegalDocument::TYPE_PRIVACY_POLICY)
            ->assertJsonPath('data.documents.2.type', LegalDocument::TYPE_INFORMED_CONSENT_PSP);

        $this->withToken($studentToken)->getJson('/api/v1/legal-documents/privacy_policy')
            ->assertOk()
            ->assertJsonPath('data.document.type', LegalDocument::TYPE_PRIVACY_POLICY)
            ->assertJsonPath('data.document.has_agreed', false);

        $this->withToken($studentToken)->getJson('/api/v1/legal-documents/tidak-ada')
            ->assertNotFound();

        $this->withToken($studentToken)->get('/api/v1/legal-documents/informed_consent_psp/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('access-control-allow-origin', '*');

        $this->withToken($studentToken)->postJson('/api/v1/legal-documents/consent', [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => false,
            'agree_informed_consent_psp' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('agree_privacy_policy');

        $this->withToken($studentToken)->postJson('/api/v1/legal-documents/consent', [
            'agreed_types' => [
                LegalDocument::TYPE_TERMS_CONDITIONS,
                LegalDocument::TYPE_PRIVACY_POLICY,
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('agree_informed_consent_psp');

        $this->assertDatabaseCount('user_legal_consents', 0);

        $this->withToken($studentToken)->postJson('/api/v1/legal-documents/consent', [
            'agree_terms_conditions' => true,
            'agree_privacy_policy' => true,
            'agree_informed_consent_psp' => true,
        ])->assertCreated()
            ->assertJsonPath('data.has_agreed_all', true)
            ->assertJsonPath('data.agreed_count', 3)
            ->assertJsonPath('data.documents.0.has_agreed', true)
            ->assertJsonPath('data.documents.1.has_agreed', true)
            ->assertJsonPath('data.documents.2.has_agreed', true);

        $this->assertDatabaseCount('user_legal_consents', 3);

        $this->withToken($studentToken)->postJson('/api/v1/legal-documents/consent', [
            'agreed_types' => LegalDocument::REQUIRED_TYPES,
        ])->assertOk()
            ->assertJsonPath('data.has_agreed_all', true);

        $this->withToken($studentToken)->deleteJson('/api/v1/legal-documents/privacy_policy')
            ->assertMethodNotAllowed();

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)->getJson('/api/v1/admin/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.summary.is_complete', true)
            ->assertJsonPath('data.summary.consented_users_count', 1);
    }
}
