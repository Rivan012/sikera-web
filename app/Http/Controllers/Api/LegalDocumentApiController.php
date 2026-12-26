<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLegalConsentRequest;
use App\Models\LegalDocument;
use App\Models\UserLegalConsent;
use App\Services\LegalDocumentPdfService;
use App\Services\LegalDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LegalDocumentApiController extends Controller
{
    public function index(Request $request, LegalDocumentService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar dokumen persetujuan berhasil dimuat.',
            'data' => $service->getUserOverview($request->user(), forApi: true),
        ]);
    }

    public function show(Request $request, string $identifier, LegalDocumentService $service): JsonResponse
    {
        $document = $this->resolveDocument($identifier);

        if (! $document) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen persetujuan tidak ditemukan.',
            ], 404);
        }

        $consent = UserLegalConsent::query()
            ->where('user_id', $request->user()->id)
            ->where('legal_document_id', $document->id)
            ->first();

        $hasAgreedCurrent = $consent !== null && $consent->document_version === $document->version;
        $needsReconsent = $consent !== null && $consent->document_version !== $document->version;

        return response()->json([
            'success' => true,
            'message' => 'Detail dokumen persetujuan berhasil dimuat.',
            'data' => [
                'document' => $service->formatUserDocument(
                    document: $document,
                    consent: $consent,
                    hasAgreedCurrent: $hasAgreedCurrent,
                    needsReconsent: $needsReconsent,
                    forApi: true,
                ),
            ],
        ]);
    }

    public function streamPdf(string $identifier, LegalDocumentPdfService $pdfService): BinaryFileResponse|JsonResponse
    {
        $document = $this->resolveDocument($identifier);

        if (! $document || ! $pdfService->exists($document->pdf_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas PDF dokumen persetujuan tidak ditemukan.',
            ], 404);
        }

        return $pdfService->streamResponse($document, allowCors: true);
    }

    public function storeConsent(
        StoreLegalConsentRequest $request,
        LegalDocumentService $service,
    ): JsonResponse {
        $result = $service->recordConsent(
            user: $request->user(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'success' => true,
            'message' => $result['created']
                ? 'Persetujuan atas ketiga dokumen berhasil disimpan.'
                : 'Persetujuan atas ketiga dokumen berhasil diperbarui.',
            'data' => $service->getUserOverview($request->user(), forApi: true),
        ], $result['created'] ? 201 : 200);
    }

    private function resolveDocument(string $identifier): ?LegalDocument
    {
        if (ctype_digit($identifier)) {
            return LegalDocument::find((int) $identifier);
        }

        if (in_array($identifier, LegalDocument::REQUIRED_TYPES, true)) {
            return LegalDocument::where('type', $identifier)->first();
        }

        return null;
    }
}
