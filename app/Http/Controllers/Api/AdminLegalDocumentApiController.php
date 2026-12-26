<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLegalDocumentRequest;
use App\Http\Requests\UpdateLegalDocumentRequest;
use App\Models\LegalDocument;
use App\Services\LegalDocumentPdfService;
use App\Services\LegalDocumentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminLegalDocumentApiController extends Controller
{
    public function index(LegalDocumentService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar dokumen legal dan PSP berhasil dimuat.',
            'data' => $service->getAdminOverview(forApi: true),
        ]);
    }

    public function show(LegalDocument $legalDocument, LegalDocumentService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Detail dokumen legal berhasil dimuat.',
            'data' => [
                'document' => $service->formatAdminDocument($legalDocument, forApi: true),
            ],
        ]);
    }

    public function store(StoreLegalDocumentRequest $request, LegalDocumentService $service): JsonResponse
    {
        $document = $service->create(
            validated: $request->validated(),
            pdfFile: $request->file('pdf_file'),
            admin: $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => "Dokumen {$document->typeLabel()} berhasil diunggah.",
            'data' => [
                'document' => $service->formatAdminDocument($document, forApi: true),
            ],
        ], 201);
    }

    public function update(
        UpdateLegalDocumentRequest $request,
        LegalDocument $legalDocument,
        LegalDocumentService $service,
    ): JsonResponse {
        $updated = $service->update(
            document: $legalDocument,
            validated: $request->validated(),
            pdfFile: $request->file('pdf_file'),
            admin: $request->user(),
            isPartial: $request->isMethod('PATCH'),
        );

        return response()->json([
            'success' => true,
            'message' => "Dokumen {$updated->typeLabel()} berhasil diperbarui.",
            'data' => [
                'document' => $service->formatAdminDocument($updated, forApi: true),
            ],
        ]);
    }

    public function destroy(LegalDocument $legalDocument, LegalDocumentService $service): JsonResponse
    {
        $label = $legalDocument->typeLabel();
        $service->delete($legalDocument);

        return response()->json([
            'success' => true,
            'message' => "Dokumen {$label} berhasil dihapus.",
        ]);
    }

    public function streamPdf(
        LegalDocument $legalDocument,
        LegalDocumentPdfService $pdfService,
    ): BinaryFileResponse|JsonResponse {
        if (! $pdfService->exists($legalDocument->pdf_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas PDF dokumen tidak ditemukan.',
            ], 404);
        }

        return $pdfService->streamResponse($legalDocument, allowCors: true);
    }
}
