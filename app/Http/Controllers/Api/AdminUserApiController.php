<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminUserRequest;
use App\Http\Requests\UpdateAdminUserRequest;
use App\Models\User;
use App\Services\EvaluationEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminUserApiController extends Controller
{
    public function index(Request $request, EvaluationEligibilityService $eligibility): JsonResponse
    {
        $requestedRole = $request->query('role');
        $roleFilter = in_array($requestedRole, User::ACTIVE_ROLES, true) ? $requestedRole : 'all';
        $searchQuery = trim((string) $request->query('q', ''));

        $usersQuery = User::whereIn('role', User::ACTIVE_ROLES);

        if ($roleFilter !== 'all') {
            $usersQuery->where('role', $roleFilter);
        }

        if ($searchQuery !== '') {
            $usersQuery->where(function ($query) use ($searchQuery): void {
                $query->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('email', 'like', "%{$searchQuery}%")
                    ->orWhere('nim', 'like', "%{$searchQuery}%")
                    ->orWhere('initials', 'like', "%{$searchQuery}%");
            });
        }

        $userModels = $usersQuery->latest()->get();
        $mahasiswaIds = $userModels
            ->filter(fn (User $user): bool => $user->role === 'mahasiswa')
            ->pluck('id')
            ->all();

        $summaries = $eligibility->summarizeUsersEvaluations($mahasiswaIds);

        $users = $userModels->map(
            fn (User $user): array => $this->formatUser($user, $summaries[$user->id] ?? null)
        )->values();

        $totalMahasiswaUsers = User::where('role', 'mahasiswa')->count();
        $totalAdminUsers = User::where('role', 'admin')->count();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengguna berhasil dimuat.',
            'data' => [
                'users' => $users,
                'filters' => [
                    'role' => $roleFilter,
                    'q' => $searchQuery !== '' ? $searchQuery : null,
                ],
                'summary' => [
                    'total_all_users' => $totalMahasiswaUsers + $totalAdminUsers,
                    'total_mahasiswa_users' => $totalMahasiswaUsers,
                    'total_admin_users' => $totalAdminUsers,
                ],
            ],
        ]);
    }

    public function show(User $user, EvaluationEligibilityService $eligibility): JsonResponse
    {
        if (! $user->hasActiveRole()) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        $summary = $user->isMahasiswa()
            ? ($eligibility->summarizeUsersEvaluations([$user->id])[$user->id] ?? null)
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Detail pengguna berhasil dimuat.',
            'data' => [
                'user' => $this->formatUser($user, $summary),
            ],
        ]);
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $initials = ! empty($validated['initials'])
            ? $validated['initials']
            : collect(explode(' ', $validated['name']))->map(fn (string $part): string => substr($part, 0, 1))->join('');

        $user = User::create([
            'name' => $validated['name'],
            'initials' => strtoupper($initials),
            'email' => $validated['email'],
            'nim' => ! empty($validated['nim']) ? strtoupper($validated['nim']) : null,
            'role' => $validated['role'],
            'usia' => $validated['usia'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'agama' => $validated['agama'] ?? null,
            'prodi' => $validated['prodi'] ?? null,
            'fakultas' => $validated['fakultas'] ?? null,
            'pendidikan_terakhir' => $validated['pendidikan_terakhir'] ?? null,
            'tempat_tinggal' => $validated['tempat_tinggal'] ?? null,
            'pendidikan_terakhir_orang_tua' => $validated['pendidikan_terakhir_orang_tua'] ?? null,
            'pekerjaan_orang_tua' => $validated['pekerjaan_orang_tua'] ?? null,
            'points' => $validated['points'] ?? 0,
            'is_biodata_filled' => $request->boolean('is_biodata_filled'),
            'pretest_completed' => $request->boolean('pretest_completed'),
            'posttest_completed' => $request->boolean('posttest_completed'),
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Pengguna {$user->name} berhasil ditambahkan.",
            'data' => [
                'user' => $this->formatUser($user),
            ],
        ], 201);
    }

    public function update(UpdateAdminUserRequest $request, User $user): JsonResponse
    {
        if (! $user->hasActiveRole()) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validated();

        if (array_key_exists('name', $validated)) {
            $user->name = $validated['name'];
        }

        if (array_key_exists('initials', $validated)) {
            $derivedInitials = ! empty($validated['initials'])
                ? $validated['initials']
                : collect(explode(' ', $user->name))->map(fn (string $part): string => substr($part, 0, 1))->join('');
            $user->initials = strtoupper($derivedInitials);
        } elseif (! $user->initials) {
            $user->initials = strtoupper(
                collect(explode(' ', $user->name))->map(fn (string $part): string => substr($part, 0, 1))->join('')
            );
        }

        if (array_key_exists('email', $validated)) {
            $user->email = $validated['email'];
        }

        if (array_key_exists('nim', $validated)) {
            $user->nim = ! empty($validated['nim']) ? strtoupper($validated['nim']) : null;
        }

        if (array_key_exists('role', $validated)) {
            $user->role = $validated['role'];
        }

        foreach (['usia', 'gender', 'agama', 'prodi', 'fakultas', 'pendidikan_terakhir', 'tempat_tinggal', 'pendidikan_terakhir_orang_tua', 'pekerjaan_orang_tua'] as $nullableField) {
            if (array_key_exists($nullableField, $validated)) {
                $user->{$nullableField} = $validated[$nullableField];
            }
        }

        if (array_key_exists('points', $validated)) {
            $user->points = $validated['points'] ?? 0;
        }

        foreach (['is_biodata_filled', 'pretest_completed', 'posttest_completed'] as $booleanField) {
            if (array_key_exists($booleanField, $validated)) {
                $user->{$booleanField} = (bool) $validated[$booleanField];
            }
        }

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => "Data pengguna {$user->name} berhasil diperbarui.",
            'data' => [
                'user' => $this->formatUser($user->fresh()),
            ],
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if (! $user->hasActiveRole()) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        if ($user->id === $request->user()?->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.',
            ], 422);
        }

        $userName = $user->name;
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => "Pengguna {$userName} berhasil dihapus.",
        ]);
    }

    /**
     * @param  array{
     *     avg_pre_score?: float|null,
     *     pretest_count?: int,
     *     post_score?: int|null,
     *     n_gain_score?: float|null
     * }|null  $summary
     * @return array<string, mixed>
     */
    private function formatUser(User $user, ?array $summary = null): array
    {
        return [
            ...$user->toArray(),
            'pretest_avg_score' => $summary['avg_pre_score'] ?? null,
            'pretest_modules_count' => $summary['pretest_count'] ?? 0,
            'posttest_score' => $summary['post_score'] ?? null,
            'n_gain_score' => $summary['n_gain_score'] ?? null,
        ];
    }
}
