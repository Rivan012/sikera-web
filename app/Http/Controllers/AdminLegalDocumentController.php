<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLegalDocumentRequest;
use App\Http\Requests\UpdateLegalDocumentRequest;
use App\Models\LegalDocument;
use App\Services\LegalDocumentPdfService;
use App\Services\LegalDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminLegalDocumentController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan dokumen legal.');
        }
    }

    public function index(LegalDocumentService $service): Response
    {
        $this->authorizeAdmin();

        return Inertia::render('Admin/LegalDocuments/Index', $service->getAdminOverview(forApi: false));
    }

    public function store(StoreLegalDocumentRequest $request, LegalDocumentService $service): RedirectResponse
    {
        $document = $service->create(
            validated: $request->validated(),
            pdfFile: $request->file('pdf_file'),
            admin: $request->user(),
        );

        return redirect()->route('admin.legal-documents.index')
            ->with('success', "Dokumen {$document->typeLabel()} berhasil diunggah.");
    }

    public function update(
        UpdateLegalDocumentRequest $request,
        LegalDocument $legalDocument,
        LegalDocumentService $service,
    ): RedirectResponse {
        $updated = $service->update(
            document: $legalDocument,
            validated: $request->validated(),
            pdfFile: $request->file('pdf_file'),
            admin: $request->user(),
            isPartial: $request->isMethod('PATCH'),
        );

        return redirect()->route('admin.legal-documents.index')
            ->with('success', "Dokumen {$updated->typeLabel()} berhasil diperbarui.");
    }

    public function destroy(LegalDocument $legalDocument, LegalDocumentService $service): RedirectResponse
    {
        $this->authorizeAdmin();

        $label = $legalDocument->typeLabel();
        $service->delete($legalDocument);

        return redirect()->route('admin.legal-documents.index')
            ->with('success', "Dokumen {$label} berhasil dihapus.");
    }

    public function streamPdf(
        LegalDocument $legalDocument,
        LegalDocumentPdfService $pdfService,
    ): BinaryFileResponse {
        $this->authorizeAdmin();

        return $pdfService->streamResponse($legalDocument);
    }
}
