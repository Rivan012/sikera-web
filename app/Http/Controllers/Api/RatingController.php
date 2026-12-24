<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RatingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ], [
            'rating.required' => 'Nilai rating wajib diisi.',
            'rating.integer' => 'Nilai rating harus berupa angka bulat antara 1 sampai 5.',
            'rating.min' => 'Nilai rating minimal 1.',
            'rating.max' => 'Nilai rating maksimal 5.',
        ]);

        $rating = Rating::updateOrCreate(
            ['user_id' => $request->user()->id],
            ['rating' => (int) $validated['rating']],
        );

        $isCreated = $rating->wasRecentlyCreated;

        return response()->json([
            'success' => true,
            'message' => $isCreated
                ? 'Terima kasih, rating Anda berhasil disimpan.'
                : 'Rating Anda berhasil diperbarui.',
            'data' => [
                'rating' => [
                    'id' => $rating->id,
                    'user_id' => $rating->user_id,
                    'rating' => $rating->rating,
                    'created_at' => $rating->created_at?->toIso8601String(),
                    'updated_at' => $rating->updated_at?->toIso8601String(),
                ],
            ],
        ], $isCreated ? 201 : 200);
    }
}
