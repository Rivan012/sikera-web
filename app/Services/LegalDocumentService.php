<?php

namespace App\Services;

use App\Models\LegalDocument;
use App\Models\User;
use App\Models\UserLegalConsent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LegalDocumentService
{
    public function __construct(
        private readonly LegalDocumentPdfService $pdfService,
    ) {}

    /**
     * @param  array{type: string, title: string, version?: string|null, description?: string|null}  $validated
     */
    public function create(array $validated, UploadedFile $pdfFile, User $admin): LegalDocument
    {
        $pdfMeta = $this->pdfService->store($pdfFile);

        try {
            return DB::transaction(function () use ($validated, $pdfMeta, $admin): LegalDocument {
                return LegalDocument::create([
                    'type' => $validated['type'],
                    'title' => trim($validated['title']),
                    'version' => filled($validated['version'] ?? null) ? trim((string) $validated['version']) : '1.0',
                    'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                    'pdf_path' => $pdfMeta['pdf_path'],
                    'pdf_original_name' => $pdfMeta['pdf_original_name'],
                    'pdf_size' => $pdfMeta['pdf_size'],
                    'created_by' => $admin->id,
                    'updated_by' => $admin->id,
                ]);
            });
        } catch (Throwable $exception) {
            $this->pdfService->delete($pdfMeta['pdf_path']);

            throw $exception;
        }
    }

    /**
     * @param  array{type?: string, title?: string, version?: string|null, description?: string|null}  $validated
     */
    public function update(
        LegalDocument $document,
        array $validated,
        ?UploadedFile $pdfFile,
        User $admin,
        bool $isPartial = false,
    ): LegalDocument {
        $oldPdfPath = $document->pdf_path;
        $newPdfMeta = $pdfFile ? $this->pdfService->store($pdfFile) : null;

        try {
            $updated = DB::transaction(function () use ($document, $validated, $newPdfMeta, $admin, $isPartial): LegalDocument {
                if (array_key_exists('type', $validated)) {
                    $document->type = $validated['type'];
                }

                if (array_key_exists('title', $validated)) {
                    $document->title = trim((string) $validated['title']);
                }

                if (array_key_exists('version', $validated)) {
                    $trimmedVersion = trim((string) ($validated['version'] ?? ''));
                    if ($trimmedVersion !== '') {
                        $document->version = $trimmedVersion;
                    } elseif (! $isPartial) {
                        $document->version = '1.0';
                    }
                }

                if (array_key_exists('description', $validated)) {
                    $trimmedDesc = trim((string) ($validated['description'] ?? ''));
                    $document->description = $trimmedDesc === '' ? null : $trimmedDesc;
                }

                if ($newPdfMeta !== null) {
                    $document->pdf_path = $newPdfMeta['pdf_path'];
                    $document->pdf_original_name = $newPdfMeta['pdf_original_name'];
                    $document->pdf_size = $newPdfMeta['pdf_size'];
                }

                $document->updated_by = $admin->id;
                $document->save();

                return $document->fresh(['creator:id,name', 'updater:id,name']) ?? $document;
            });
        } catch (Throwable $exception) {
            if ($newPdfMeta !== null) {
                $this->pdfService->delete($newPdfMeta['pdf_path']);
            }

            throw $exception;
        }

        if ($newPdfMeta !== null && $oldPdfPath !== $newPdfMeta['pdf_path']) {
            $this->pdfService->delete($oldPdfPath);
        }

        return $updated;
    }

    public function delete(LegalDocument $document): void
    {
        $pdfPath = $document->pdf_path;
        $document->delete();
        $this->pdfService->delete($pdfPath);
    }

    /**
     * @return Collection<int, LegalDocument>
     */
    public function orderedDocuments(): Collection
    {
        return LegalDocument::query()
            ->with(['creator:id,name', 'updater:id,name'])
            ->withCount('consents')
            ->get()
            ->sortBy(fn (LegalDocument $doc): int => LegalDocument::orderForType($doc->type))
            ->values();
    }

    /**
     * @return array{
     *     documents: list<array<string, mixed>>,
     *     required_types: list<string>,
     *     missing_types: list<string>,
     *     type_options: list<array{type: string, label: string, default_title: string, uploaded: bool}>,
     *     summary: array{
     *         total_documents: int,
     *         required_documents: int,
     *         is_empty: bool,
     *         is_complete: bool,
     *         consented_users_count: int
     *     }
     * }
     */
    public function getAdminOverview(bool $forApi = false): array
    {
        $documents = $this->orderedDocuments();
        $uploadedTypes = $documents->pluck('type')->all();
        $missingTypes = array_values(array_diff(LegalDocument::REQUIRED_TYPES, $uploadedTypes));
        $isComplete = $missingTypes === [];

        $consentedUsersCount = 0;
        if ($isComplete) {
            $consentedUsersCount = DB::table('user_legal_consents as ulc')
                ->join('legal_documents as ld', 'ld.id', '=', 'ulc.legal_document_id')
                ->whereColumn('ulc.document_version', 'ld.version')
                ->whereIn('ld.type', LegalDocument::REQUIRED_TYPES)
                ->groupBy('ulc.user_id')
                ->havingRaw('COUNT(DISTINCT ld.type) = ?', [count(LegalDocument::REQUIRED_TYPES)])
                ->get(['ulc.user_id'])
                ->count();
        }

        $typeOptions = [];
        foreach (LegalDocument::REQUIRED_TYPES as $type) {
            $typeOptions[] = [
                'type' => $type,
                'label' => LegalDocument::labelForType($type),
                'default_title' => LegalDocument::TYPE_DEFAULT_TITLES[$type] ?? LegalDocument::labelForType($type),
                'uploaded' => in_array($type, $uploadedTypes, true),
            ];
        }

        return [
            'documents' => $documents->map(
                fn (LegalDocument $document): array => $this->formatAdminDocument($document, $forApi)
            )->values()->all(),
            'required_types' => LegalDocument::REQUIRED_TYPES,
            'missing_types' => $missingTypes,
            'type_options' => $typeOptions,
            'summary' => [
                'total_documents' => $documents->count(),
                'required_documents' => count(LegalDocument::REQUIRED_TYPES),
                'is_empty' => $documents->isEmpty(),
                'is_complete' => $isComplete,
                'consented_users_count' => $consentedUsersCount,
            ],
        ];
    }

    /**
     * @return array{
     *     documents: list<array<string, mixed>>,
     *     required_types: list<string>,
     *     missing_types: list<string>,
     *     missing_type_labels: list<string>,
     *     is_empty: bool,
     *     is_complete_documents: bool,
     *     agreed_count: int,
     *     required_count: int,
     *     has_agreed_all: bool,
     *     all_agreed_at: string|null
     * }
     */
    public function getUserOverview(User $user, bool $forApi = false): array
    {
        $documents = LegalDocument::query()
            ->get()
            ->sortBy(fn (LegalDocument $doc): int => LegalDocument::orderForType($doc->type))
            ->values();

        $consents = $documents->isEmpty()
            ? collect()
            : UserLegalConsent::query()
                ->where('user_id', $user->id)
                ->whereIn('legal_document_id', $documents->pluck('id'))
                ->get()
                ->keyBy('legal_document_id');

        $uploadedTypes = $documents->pluck('type')->all();
        $missingTypes = array_values(array_diff(LegalDocument::REQUIRED_TYPES, $uploadedTypes));
        $missingTypeLabels = array_map(
            static fn (string $type): string => LegalDocument::labelForType($type),
            $missingTypes,
        );

        $agreedCount = 0;
        /** @var Carbon|null $latestAgreedAt */
        $latestAgreedAt = null;

        $formattedDocs = $documents->map(function (LegalDocument $document) use ($consents, $forApi, &$agreedCount, &$latestAgreedAt): array {
            /** @var UserLegalConsent|null $consent */
            $consent = $consents->get($document->id);
            $hasAgreedCurrent = $consent !== null && $consent->document_version === $document->version;
            $needsReconsent = $consent !== null && $consent->document_version !== $document->version;

            if ($hasAgreedCurrent) {
                $agreedCount++;
                if ($consent->agreed_at && ($latestAgreedAt === null || $consent->agreed_at->gt($latestAgreedAt))) {
                    $latestAgreedAt = $consent->agreed_at;
                }
            }

            return $this->formatUserDocument($document, $consent, $hasAgreedCurrent, $needsReconsent, $forApi);
        })->values()->all();

        $isCompleteDocuments = $missingTypes === [];
        $requiredCount = count(LegalDocument::REQUIRED_TYPES);
        $hasAgreedAll = $isCompleteDocuments && $agreedCount === $requiredCount;

        return [
            'documents' => $formattedDocs,
            'required_types' => LegalDocument::REQUIRED_TYPES,
            'missing_types' => $missingTypes,
            'missing_type_labels' => $missingTypeLabels,
            'is_empty' => $documents->isEmpty(),
            'is_complete_documents' => $isCompleteDocuments,
            'agreed_count' => $agreedCount,
            'required_count' => $requiredCount,
            'has_agreed_all' => $hasAgreedAll,
            'all_agreed_at' => $hasAgreedAll ? $latestAgreedAt?->toIso8601String() : null,
        ];
    }

    /**
     * @return array{created: bool, agreed_at: Carbon}
     */
    public function recordConsent(User $user, ?string $ipAddress, ?string $userAgent): array
    {
        $documents = LegalDocument::query()
            ->whereIn('type', LegalDocument::REQUIRED_TYPES)
            ->get()
            ->keyBy('type');

        $missingTypes = array_values(array_diff(LegalDocument::REQUIRED_TYPES, $documents->keys()->all()));
        if ($missingTypes !== []) {
            throw ValidationException::withMessages([
                'documents' => 'Ketiga dokumen (Syarat dan Ketentuan, Kebijakan Privasi, serta Lembar Informed Consent dan PSP) belum seluruhnya tersedia.',
            ]);
        }

        $now = now();
        $cleanUserAgent = filled($userAgent) ? Str::limit(trim((string) $userAgent), 500, '') : null;

        $wasAlreadyComplete = DB::transaction(function () use ($user, $documents, $now, $ipAddress, $cleanUserAgent): bool {
            $existing = UserLegalConsent::query()
                ->where('user_id', $user->id)
                ->whereIn('legal_document_id', $documents->pluck('id'))
                ->get()
                ->keyBy('legal_document_id');

            $alreadyComplete = true;
            foreach (LegalDocument::REQUIRED_TYPES as $type) {
                /** @var LegalDocument $doc */
                $doc = $documents->get($type);
                /** @var UserLegalConsent|null $consent */
                $consent = $existing->get($doc->id);

                if ($consent === null || $consent->document_version !== $doc->version) {
                    $alreadyComplete = false;
                }

                UserLegalConsent::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'legal_document_id' => $doc->id,
                    ],
                    [
                        'document_type' => $doc->type,
                        'document_version' => $doc->version,
                        'agreed_at' => $now,
                        'ip_address' => $ipAddress,
                        'user_agent' => $cleanUserAgent,
                    ],
                );
            }

            return $alreadyComplete;
        });

        return [
            'created' => ! $wasAlreadyComplete,
            'agreed_at' => $now,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatAdminDocument(LegalDocument $document, bool $forApi = false): array
    {
        $document->loadMissing(['creator:id,name', 'updater:id,name']);
        $consentsCount = $document->consents_count ?? $document->consents()->count();

        return [
            'id' => $document->id,
            'type' => $document->type,
            'type_label' => $document->typeLabel(),
            'title' => $document->title,
            'version' => $document->version,
            'description' => $document->description,
            'pdf_original_name' => $document->pdf_original_name,
            'pdf_size' => $document->pdf_size,
            'pdf_size_label' => $document->formattedPdfSize(),
            'pdf_url' => $forApi
                ? url("/api/v1/admin/legal-documents/{$document->id}/pdf")
                : route('admin.legal-documents.pdf', $document->id),
            'consents_count' => (int) $consentsCount,
            'created_by_name' => $document->creator?->name,
            'updated_by_name' => $document->updater?->name,
            'created_at' => $document->created_at?->toIso8601String(),
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatUserDocument(
        LegalDocument $document,
        ?UserLegalConsent $consent,
        bool $hasAgreedCurrent,
        bool $needsReconsent,
        bool $forApi = false,
    ): array {
        return [
            'id' => $document->id,
            'type' => $document->type,
            'type_label' => $document->typeLabel(),
            'title' => $document->title,
            'version' => $document->version,
            'description' => $document->description,
            'pdf_original_name' => $document->pdf_original_name,
            'pdf_size' => $document->pdf_size,
            'pdf_size_label' => $document->formattedPdfSize(),
            'pdf_url' => $forApi
                ? url("/api/v1/legal-documents/{$document->id}/pdf")
                : route('legal-documents.pdf', $document->id),
            'has_agreed' => $hasAgreedCurrent,
            'needs_reconsent' => $needsReconsent,
            'agreed_version' => $consent?->document_version,
            'agreed_at' => $consent?->agreed_at?->toIso8601String(),
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }
}
