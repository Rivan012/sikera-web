<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLegalConsentRequest;
use App\Models\LegalDocument;
use App\Services\LegalDocumentPdfService;
use App\Services\LegalDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LegalDocumentController extends Controller
{
    public function index(Request $request, LegalDocumentService $service): Response
    {
        return Inertia::render('LegalDocuments/Index', $service->getUserOverview($request->user(), forApi: false));
    }

    public function streamPdf(
        LegalDocument $legalDocument,
        LegalDocumentPdfService $pdfService,
    ): BinaryFileResponse {
        return $pdfService->streamResponse($legalDocument);
    }

    public function storeConsent(
        StoreLegalConsentRequest $request,
        LegalDocumentService $service,
    ): RedirectResponse {
        $service->recordConsent(
            user: $request->user(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()->route('legal-documents.index')
            ->with('success', 'Persetujuan atas Syarat dan Ketentuan, Kebijakan Privasi, serta Lembar Informed Consent dan PSP berhasil disimpan.');
    }
}
