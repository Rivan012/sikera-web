<?php

namespace App\Services;

use App\Models\LegalDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LegalDocumentPdfService
{
    public const DISK = 'local';

    public const DIRECTORY = 'legal-documents';

    /**
     * @return array{pdf_path: string, pdf_original_name: string, pdf_size: int}
     */
    public function store(UploadedFile $file): array
    {
        $storedPath = $file->store(self::DIRECTORY, self::DISK);
        abort_if($storedPath === false, 500, 'Berkas PDF gagal disimpan.');

        $originalName = trim((string) basename($file->getClientOriginalName()));
        if ($originalName === '' || ! str_ends_with(strtolower($originalName), '.pdf')) {
            $originalName = 'dokumen-legal.pdf';
        }

        return [
            'pdf_path' => $storedPath,
            'pdf_original_name' => Str::limit($originalName, 255, ''),
            'pdf_size' => (int) ($file->getSize() ?: 0),
        ];
    }

    public function delete(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function exists(?string $path): bool
    {
        return filled($path) && Storage::disk(self::DISK)->exists($path);
    }

    public function streamResponse(LegalDocument $document, bool $allowCors = false): BinaryFileResponse
    {
        if (! $this->exists($document->pdf_path)) {
            abort(404, 'Berkas PDF dokumen tidak ditemukan.');
        }

        $displayName = $document->pdf_original_name ?: $document->type.'.pdf';
        $safeFilename = preg_replace('/["\r\n\\\\\/]+/', '_', $displayName) ?: 'dokumen-legal.pdf';

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache, must-revalidate',
        ];

        if ($allowCors) {
            $headers['Access-Control-Allow-Origin'] = '*';
            $headers['Access-Control-Allow-Methods'] = 'GET, OPTIONS';
            $headers['Access-Control-Allow-Headers'] = 'Authorization, Content-Type, Range';
            $headers['Access-Control-Expose-Headers'] = 'Content-Length, Content-Range, Accept-Ranges';
        }

        return response()->file(Storage::disk(self::DISK)->path($document->pdf_path), $headers);
    }
}
