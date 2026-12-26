<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EvaluationEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminUserController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan pengguna.');
        }
    }

    public function index(Request $request, EvaluationEligibilityService $eligibility)
    {
        $this->authorizeAdmin();

        $requestedRole = $request->query('role');
        $roleFilter = in_array($requestedRole, User::ACTIVE_ROLES, true) ? $requestedRole : 'all';
        $searchQuery = $request->query('q');

        $usersQuery = User::whereIn('role', User::ACTIVE_ROLES);

        if ($roleFilter && $roleFilter !== 'all') {
            $usersQuery->where('role', $roleFilter);
        }

        if ($searchQuery) {
            $usersQuery->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('email', 'like', "%{$searchQuery}%")
                    ->orWhere('nim', 'like', "%{$searchQuery}%")
                    ->orWhere('initials', 'like', "%{$searchQuery}%");
            });
        }

        $userModels = $usersQuery->latest()->get();
        $mahasiswaIds = $userModels
            ->filter(fn (User $u): bool => $u->role === 'mahasiswa')
            ->pluck('id')
            ->all();
        $summaries = $eligibility->summarizeUsersEvaluations($mahasiswaIds);

        $users = $userModels->map(function (User $u) use ($summaries): array {
            $summary = $summaries[$u->id] ?? null;

            return [
                ...$u->toArray(),
                'pretest_avg_score' => $summary['avg_pre_score'] ?? null,
                'pretest_modules_count' => $summary['pretest_count'] ?? 0,
                'posttest_score' => $summary['post_score'] ?? null,
                'n_gain_score' => $summary['n_gain_score'] ?? null,
            ];
        })->values()->all();

        $totalAllUsers = User::whereIn('role', User::ACTIVE_ROLES)->count();
        $totalMhsUsers = User::where('role', 'mahasiswa')->count();
        $totalAdminUsers = User::where('role', 'admin')->count();

        return Inertia::render('Admin/Users/Index', compact(
            'users',
            'roleFilter',
            'searchQuery',
            'totalAllUsers',
            'totalMhsUsers',
            'totalAdminUsers'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'initials' => 'nullable|string|max:50',
            'email' => 'required|string|email|max:255|unique:users,email',
            'nim' => 'nullable|string|max:50|unique:users,nim',
            'role' => ['required', Rule::in(User::ACTIVE_ROLES)],
            'usia' => 'nullable|integer|min:10|max:100',
            'gender' => 'nullable|in:L,P',
            'agama' => 'nullable|string|max:100',
            'prodi' => 'nullable|string|max:255',
            'fakultas' => 'nullable|string|max:255',
            'pendidikan_terakhir' => 'nullable|string|max:100',
            'tempat_tinggal' => ['nullable', 'string', Rule::in(User::TEMPAT_TINGGAL_OPTIONS)],
            'pendidikan_terakhir_orang_tua' => 'nullable|string|max:100',
            'pekerjaan_orang_tua' => 'nullable|string|max:150',
            'points' => 'nullable|integer|min:0',
            'is_biodata_filled' => 'nullable|boolean',
            'pretest_completed' => 'nullable|boolean',
            'posttest_completed' => 'nullable|boolean',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $initials = ! empty($validated['initials'])
            ? $validated['initials']
            : collect(explode(' ', $validated['name']))->map(fn ($part) => substr($part, 0, 1))->join('');

        User::create([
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

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna {$validated['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'initials' => 'nullable|string|max:50',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'nim' => ['nullable', 'string', 'max:50', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in(User::ACTIVE_ROLES)],
            'usia' => 'nullable|integer|min:10|max:100',
            'gender' => 'nullable|in:L,P',
            'agama' => 'nullable|string|max:100',
            'prodi' => 'nullable|string|max:255',
            'fakultas' => 'nullable|string|max:255',
            'pendidikan_terakhir' => 'nullable|string|max:100',
            'tempat_tinggal' => ['nullable', 'string', Rule::in(User::TEMPAT_TINGGAL_OPTIONS)],
            'pendidikan_terakhir_orang_tua' => 'nullable|string|max:100',
            'pekerjaan_orang_tua' => 'nullable|string|max:150',
            'points' => 'nullable|integer|min:0',
            'is_biodata_filled' => 'nullable|boolean',
            'pretest_completed' => 'nullable|boolean',
            'posttest_completed' => 'nullable|boolean',
            'password' => 'nullable|string|min:6|confirmed',
        ]);

        $initials = ! empty($validated['initials'])
            ? $validated['initials']
            : ($user->initials ?: collect(explode(' ', $validated['name']))->map(fn ($part) => substr($part, 0, 1))->join(''));

        $user->name = $validated['name'];
        $user->initials = strtoupper($initials);
        $user->email = $validated['email'];
        $user->nim = ! empty($validated['nim']) ? strtoupper($validated['nim']) : null;
        $user->role = $validated['role'];
        $user->usia = $validated['usia'] ?? null;
        $user->gender = $validated['gender'] ?? null;
        $user->agama = $validated['agama'] ?? null;
        $user->prodi = $validated['prodi'] ?? null;
        $user->fakultas = $validated['fakultas'] ?? null;
        $user->pendidikan_terakhir = $validated['pendidikan_terakhir'] ?? null;
        $user->tempat_tinggal = $validated['tempat_tinggal'] ?? null;
        $user->pendidikan_terakhir_orang_tua = $validated['pendidikan_terakhir_orang_tua'] ?? null;
        $user->pekerjaan_orang_tua = $validated['pekerjaan_orang_tua'] ?? null;
        $user->points = $validated['points'] ?? 0;
        $user->is_biodata_filled = $request->boolean('is_biodata_filled');
        $user->pretest_completed = $request->boolean('pretest_completed');
        $user->posttest_completed = $request->boolean('posttest_completed');

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return redirect()->route('admin.users.index')
            ->with('success', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(User $user)
    {
        $this->authorizeAdmin();

        if ($user->id === Auth::id()) {
            return redirect()->route('admin.users.index')
                ->withErrors(['error' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.']);
        }

        $userName = $user->name;
        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna {$userName} berhasil dihapus.");
    }
}
