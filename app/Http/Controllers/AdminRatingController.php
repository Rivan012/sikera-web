<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAdminRatingRequest;
use App\Models\Rating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminRatingController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan rating.');
        }
    }

    public function index(Request $request): Response
    {
        $this->authorizeAdmin();

        $rawRating = (string) $request->query('rating', 'all');
        $ratingFilter = in_array($rawRating, ['1', '2', '3', '4', '5'], true) ? $rawRating : 'all';
        $searchQuery = trim((string) $request->query('q', ''));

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

        $ratings = $query->latest('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Rating $item): array => [
                'id' => $item->id,
                'rating' => $item->rating,
                'created_at' => $item->created_at?->format('d M Y, H:i'),
                'updated_at' => $item->updated_at?->format('d M Y, H:i'),
                'user' => $item->user ? [
                    'id' => $item->user->id,
                    'name' => $item->user->name,
                    'initials' => $item->user->initials,
                    'email' => $item->user->email,
                    'nim' => $item->user->nim,
                    'prodi' => $item->user->prodi,
                    'fakultas' => $item->user->fakultas,
                    'role' => $item->user->role,
                ] : null,
            ]);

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

        return Inertia::render('Admin/Ratings/Index', [
            'ratings' => $ratings,
            'ratingFilter' => $ratingFilter,
            'searchQuery' => $searchQuery,
            'totalRatings' => $totalRatings,
            'averageRating' => $averageRating,
            'distribution' => $distribution,
        ]);
    }

    public function update(UpdateAdminRatingRequest $request, Rating $rating): RedirectResponse
    {
        $rating->update([
            'rating' => (int) $request->validated('rating'),
        ]);

        return redirect()->route('admin.ratings.index')
            ->with('success', 'Nilai rating pengguna berhasil diperbarui.');
    }

    public function destroy(Rating $rating): RedirectResponse
    {
        $this->authorizeAdmin();

        $userName = $rating->user?->name ?? 'pengguna';
        $rating->delete();

        return redirect()->route('admin.ratings.index')
            ->with('success', "Rating dari {$userName} berhasil dihapus.");
    }
}
