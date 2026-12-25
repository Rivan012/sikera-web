<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminRatingRequest;
use App\Http\Requests\UpdateAdminRatingRequest;
use App\Models\Rating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminRatingApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rawRating = (string) $request->query('rating', 'all');
        $ratingFilter = in_array($rawRating, ['1', '2', '3', '4', '5'], true) ? $rawRating : 'all';
        $searchQuery = trim((string) $request->query('q', ''));
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $query = Rating::with('user:id,name,initials,email,nim,prodi,fakultas,role');

        if ($ratingFilter !== 'all') {
            $query->where('rating', (int) $ratingFilter);
        }

        if ($searchQuery !== '') {
            $query->whereHas('user', function ($builder) use ($searchQuery): void {
                $builder->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('email', 'like', "%{$searchQuery}%")
                    ->orWhere('nim', 'like', "%{$searchQuery}%")
                    ->orWhere('prodi', 'like', "%{$searchQuery}%")
                    ->orWhere('fakultas', 'like', "%{$searchQuery}%");
            });
        }

        $paginator = $query->latest('updated_at')->paginate($perPage);

        $countsByScore = Rating::query()
            ->select('rating', DB::raw('COUNT(*) as total'))
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $totalRatings = (int) $countsByScore->sum();
        $weightedSum = 0;
        $distribution = [];

        foreach ([5, 4, 3, 2, 1] as $score) {
            $count = (int) ($countsByScore->get($score) ?? 0);
            $weightedSum += $score * $count;
            $distribution[] = [
                'rating' => $score,
                'count' => $count,
                'percentage' => $totalRatings > 0 ? round(($count / $totalRatings) * 100, 1) : 0.0,
            ];
        }

        $averageRating = $totalRatings > 0 ? round($weightedSum / $totalRatings, 2) : null;

        return response()->json([
            'success' => true,
            'message' => 'Daftar rating aplikasi berhasil dimuat.',
            'data' => [
                'ratings' => $paginator->getCollection()->map(fn (Rating $item): array => $this->formatRating($item))->values(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'filters' => [
                    'rating' => $ratingFilter,
                    'q' => $searchQuery !== '' ? $searchQuery : null,
                ],
                'summary' => [
                    'total_ratings' => $totalRatings,
                    'average_rating' => $averageRating,
                    'distribution' => $distribution,
                ],
            ],
        ]);
    }

    public function show(Rating $rating): JsonResponse
    {
        $rating->loadMissing('user:id,name,initials,email,nim,prodi,fakultas,role');

        return response()->json([
            'success' => true,
            'message' => 'Detail rating berhasil dimuat.',
            'data' => [
                'rating' => $this->formatRating($rating),
            ],
        ]);
    }

    public function store(StoreAdminRatingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $rating = Rating::updateOrCreate(
            ['user_id' => (int) $validated['user_id']],
            ['rating' => (int) $validated['rating']],
        );

        $isCreated = $rating->wasRecentlyCreated;
        $rating->load('user:id,name,initials,email,nim,prodi,fakultas,role');

        return response()->json([
            'success' => true,
            'message' => $isCreated
                ? 'Rating pengguna berhasil ditambahkan.'
                : 'Rating pengguna berhasil diperbarui.',
            'data' => [
                'rating' => $this->formatRating($rating),
            ],
        ], $isCreated ? 201 : 200);
    }

    public function update(UpdateAdminRatingRequest $request, Rating $rating): JsonResponse
    {
        $rating->update([
            'rating' => (int) $request->validated('rating'),
        ]);

        $rating->load('user:id,name,initials,email,nim,prodi,fakultas,role');

        return response()->json([
            'success' => true,
            'message' => 'Nilai rating pengguna berhasil diperbarui.',
            'data' => [
                'rating' => $this->formatRating($rating->fresh('user:id,name,initials,email,nim,prodi,fakultas,role')),
            ],
        ]);
    }

    public function destroy(Rating $rating): JsonResponse
    {
        $userName = $rating->user?->name ?? 'pengguna';
        $rating->delete();

        return response()->json([
            'success' => true,
            'message' => "Rating dari {$userName} berhasil dihapus.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRating(Rating $rating): array
    {
        return [
            'id' => $rating->id,
            'user_id' => $rating->user_id,
            'rating' => $rating->rating,
            'created_at' => $rating->created_at?->toIso8601String(),
            'updated_at' => $rating->updated_at?->toIso8601String(),
            'updated_at_label' => $rating->updated_at?->format('d M Y, H:i'),
            'user' => $rating->user ? [
                'id' => $rating->user->id,
                'name' => $rating->user->name,
                'initials' => $rating->user->initials,
                'email' => $rating->user->email,
                'nim' => $rating->user->nim,
                'prodi' => $rating->user->prodi,
                'fakultas' => $rating->user->fakultas,
                'role' => $rating->user->role,
            ] : null,
        ];
    }
}
