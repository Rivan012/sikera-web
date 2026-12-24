<?php

namespace App\Services;

use App\Models\EducationalModule;
use App\Models\ModuleTopic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ModuleMaterialService
{
    public function __construct(
        private readonly ModuleBannerService $bannerService,
        private readonly ModuleTopicPdfService $pdfService,
    ) {}

    /**
     * Buat modul baru beserta subbab pertamanya secara atomik.
     *
     * @param  array<string, mixed>  $validated
     * @return array{module: EducationalModule, topic: ModuleTopic}
     */
    public function createModuleWithFirstTopic(
        array $validated,
        ?UploadedFile $bannerFile,
        string $bannerMode,
        string $bannerTheme,
    ): array {
        $bannerPath = $this->bannerService->handleBanner(
            moduleNumber: (int) $validated['module_number'],
            title: $validated['title'],
            subtitle: $validated['subtitle'] ?? null,
            uploadedFile: $bannerFile,
            manualUrl: $validated['banner_image'] ?? null,
            bannerMode: $bannerMode,
            colorTheme: $bannerTheme,
        );

        $pdfFile = $validated['pdf_file'] ?? null;
        $pdfData = $pdfFile instanceof UploadedFile ? $this->pdfService->store($pdfFile) : [];

        try {
            return DB::transaction(function () use ($validated, $bannerPath, $pdfData): array {
                $module = EducationalModule::create([
                    'module_number' => $validated['module_number'],
                    'title' => $validated['title'],
                    'subtitle' => $validated['subtitle'] ?? null,
                    'description' => $validated['description'],
                    'banner_image' => $bannerPath,
                    'estimated_time' => $validated['estimated_time'],
                ]);

                $topic = ModuleTopic::create([
                    'educational_module_id' => $module->id,
                    'topic_code' => $validated['topic_code'],
                    'title' => $validated['topic_title'],
                    'youtube_video_id' => $validated['youtube_video_id'] ?? null,
                    'material_description' => $validated['material_description'] ?? null,
                    'content_html' => null,
                    ...$pdfData,
                    'order_index' => 1,
                ]);

                return [
                    'module' => $module,
                    'topic' => $topic,
                ];
            });
        } catch (Throwable $e) {
            $this->pdfService->delete($pdfData['pdf_path'] ?? null);

            throw $e;
        }
    }

    /**
     * Tambahkan subbab baru pada modul yang sudah ada.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createTopic(EducationalModule $module, array $validated): ModuleTopic
    {
        $orderIndex = ((int) $module->topics()->max('order_index')) + 1;
        $pdfFile = $validated['pdf_file'] ?? null;
        $pdfData = $pdfFile instanceof UploadedFile ? $this->pdfService->store($pdfFile) : [];

        try {
            return ModuleTopic::create([
                'educational_module_id' => $module->id,
                'topic_code' => $validated['topic_code'],
                'title' => $validated['title'],
                'youtube_video_id' => $validated['youtube_video_id'] ?? null,
                'material_description' => $validated['material_description'] ?? null,
                'content_html' => null,
                ...$pdfData,
                'order_index' => $orderIndex,
            ]);
        } catch (Throwable $e) {
            $this->pdfService->delete($pdfData['pdf_path'] ?? null);

            throw $e;
        }
    }

    /**
     * Perbarui data dan materi subbab secara atomik serta bersihkan PDF lama bila terganti.
     *
     * @param  array<string, mixed>  $validated
     */
    public function updateTopic(int $topicId, array $validated, ?int $moduleId = null, bool $isPartial = false): ModuleTopic
    {
        $type = $validated['material_type'] ?? null;
        $pdfFile = $validated['pdf_file'] ?? null;
        $pdfData = $pdfFile instanceof UploadedFile ? $this->pdfService->store($pdfFile) : [];

        try {
            [$topic, $replacedPdfPath] = DB::transaction(function () use ($topicId, $moduleId, $validated, $type, $pdfData, $isPartial): array {
                $query = ModuleTopic::lockForUpdate();
                if ($moduleId !== null) {
                    $query->where('educational_module_id', $moduleId);
                }

                $topic = $query->findOrFail($topicId);
                $oldPdfPath = $topic->pdf_path;

                $attributes = [...$pdfData];
                if (array_key_exists('topic_code', $validated)) {
                    $attributes['topic_code'] = $validated['topic_code'];
                }
                if (array_key_exists('title', $validated)) {
                    $attributes['title'] = $validated['title'];
                }
                if (array_key_exists('material_description', $validated)) {
                    $attributes['material_description'] = $validated['material_description'];
                }

                if ($type === 'video') {
                    $youtubeId = $validated['youtube_video_id'] ?? ($isPartial ? $topic->youtube_video_id : null);
                    if (blank($youtubeId)) {
                        throw ValidationException::withMessages(['youtube_video_id' => 'Tautan video YouTube wajib diisi.']);
                    }

                    $attributes['youtube_video_id'] = $youtubeId;
                    $attributes['pdf_path'] = null;
                    $attributes['pdf_original_name'] = null;
                    $attributes['pdf_size'] = null;
                } elseif ($type === 'pdf' && ! $topic->hasPdf() && filled($topic->youtube_video_id)) {
                    if ($pdfData === []) {
                        throw ValidationException::withMessages(['pdf_file' => 'Unggah PDF untuk menggantikan video YouTube.']);
                    }

                    $attributes['youtube_video_id'] = null;
                    if (! array_key_exists('material_description', $validated)) {
                        $attributes['material_description'] = null;
                    }
                } elseif ($type === null && (! $isPartial || array_key_exists('youtube_video_id', $validated))) {
                    $attributes['youtube_video_id'] = $validated['youtube_video_id'] ?? null;
                }

                $topic->update($attributes);

                return [$topic->fresh(), $oldPdfPath !== $topic->pdf_path ? $oldPdfPath : null];
            });
        } catch (Throwable $e) {
            $this->pdfService->delete($pdfData['pdf_path'] ?? null);

            throw $e;
        }

        $this->pdfService->delete($replacedPdfPath);

        return $topic;
    }

    public function deleteTopic(int $topicId, ?int $moduleId = null): ModuleTopic
    {
        $query = ModuleTopic::query();
        if ($moduleId !== null) {
            $query->where('educational_module_id', $moduleId);
        }

        $topic = $query->findOrFail($topicId);
        $pdfPath = $topic->pdf_path;

        $topic->delete();
        $this->pdfService->delete($pdfPath);

        return $topic;
    }

    /**
     * Urutkan ulang urutan tampil subbab (order_index) tanpa mengubah kode subbab.
     *
     * @param  list<int>  $topicIds
     * @return Collection<int, ModuleTopic>
     */
    public function reorderTopics(EducationalModule $module, array $topicIds): Collection
    {
        $normalizedIds = array_map('intval', $topicIds);

        return DB::transaction(function () use ($module, $normalizedIds): Collection {
            $existingIds = ModuleTopic::where('educational_module_id', $module->id)
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $sortedExisting = $existingIds;
            $sortedIncoming = $normalizedIds;
            sort($sortedExisting);
            sort($sortedIncoming);

            if ($sortedExisting !== $sortedIncoming) {
                throw ValidationException::withMessages([
                    'topic_ids' => 'Daftar urutan harus memuat seluruh subbab milik modul ini tanpa ID dari modul lain.',
                ]);
            }

            foreach ($normalizedIds as $index => $topicId) {
                ModuleTopic::where('educational_module_id', $module->id)
                    ->whereKey($topicId)
                    ->update(['order_index' => $index + 1]);
            }

            return $module->topics()->orderBy('order_index')->get();
        });
    }
}
