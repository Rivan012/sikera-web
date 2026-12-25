<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminPosterRequest;
use App\Http\Requests\UpdateAdminPosterRequest;
use App\Models\KesproFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AdminPosterApiController extends Controller
{
    public function index(): JsonResponse
    {
        $posters = KesproFeed::latest()->get()->map(
            fn (KesproFeed $poster): array => $this->formatPoster($poster)
        )->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar poster Kaspro berhasil dimuat.',
            'data' => [
                'posters' => $posters,
            ],
        ]);
    }

    public function show(KesproFeed $poster): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Detail poster Kaspro berhasil dimuat.',
            'data' => [
                'poster' => $this->formatPoster($poster),
            ],
        ]);
    }

    public function store(StoreAdminPosterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $imagePath = '/images/feed-new.svg';

        if ($request->hasFile('image_file')) {
            $storedPath = $request->file('image_file')->store('posters', 'public');
            $imagePath = '/storage/'.$storedPath;
        }

        $poster = KesproFeed::create([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'image_path' => $imagePath,
            'caption' => $validated['caption'],
            'share_text' => ! empty($validated['share_text']) ? $validated['share_text'] : 'Edukasi SIKERA UNIB',
            'download_count' => 0,
            'share_count' => 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Poster visual Kaspro baru berhasil diunggah.',
            'data' => [
                'poster' => $this->formatPoster($poster),
            ],
        ], 201);
    }

    public function update(UpdateAdminPosterRequest $request, KesproFeed $poster): JsonResponse
    {
        $validated = $request->validated();
        $oldImagePath = $poster->image_path;

        foreach (['title', 'category', 'caption'] as $field) {
            if (array_key_exists($field, $validated)) {
                $poster->{$field} = $validated[$field];
            }
        }

        if (array_key_exists('share_text', $validated)) {
            $poster->share_text = ! empty($validated['share_text']) ? $validated['share_text'] : 'Edukasi SIKERA UNIB';
        }

        if ($request->hasFile('image_file')) {
            $storedPath = $request->file('image_file')->store('posters', 'public');
            $poster->image_path = '/storage/'.$storedPath;
        }

        $poster->save();

        if ($poster->image_path !== $oldImagePath) {
            $this->deleteStoredImageIfOwned($oldImagePath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Poster "'.$poster->title.'" berhasil diperbarui.',
            'data' => [
                'poster' => $this->formatPoster($poster->fresh()),
            ],
        ]);
    }

    public function destroy(KesproFeed $poster): JsonResponse
    {
        $title = $poster->title;
        $imagePath = $poster->image_path;

        $poster->delete();
        $this->deleteStoredImageIfOwned($imagePath);

        return response()->json([
            'success' => true,
            'message' => 'Poster "'.$title.'" berhasil dihapus.',
        ]);
    }

    private function deleteStoredImageIfOwned(?string $imagePath): void
    {
        if (! is_string($imagePath) || ! str_starts_with($imagePath, '/storage/posters/')) {
            return;
        }

        $relativePath = substr($imagePath, strlen('/storage/'));
        Storage::disk('public')->delete($relativePath);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPoster(KesproFeed $poster): array
    {
        return [
            'id' => $poster->id,
            'title' => $poster->title,
            'category' => $poster->category,
            'image_path' => $poster->image_path,
            'image_url' => url($poster->image_path),
            'caption' => $poster->caption,
            'share_text' => $poster->share_text,
            'download_count' => $poster->download_count,
            'share_count' => $poster->share_count,
            'created_at' => $poster->created_at?->toIso8601String(),
            'updated_at' => $poster->updated_at?->toIso8601String(),
        ];
    }
}
