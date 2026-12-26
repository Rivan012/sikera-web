<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBiodataRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin()
    {
        $user = Auth::user();
        if ($user?->hasActiveRole()) {
            if ($user->isMahasiswa()) {
                if (! $user->is_biodata_filled) {
                    return redirect()->route('biodata.show');
                }

                return redirect()->route('mahasiswa.dashboard');
            }

            return redirect()->route('admin.dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt([...$credentials, 'role' => User::ACTIVE_ROLES], $request->boolean('remember'))) {
            $request->session()->regenerate();
            $user = Auth::user();

            if ($user->isMahasiswa()) {
                if (! $user->is_biodata_filled) {
                    return redirect()->route('biodata.show');
                }

                return redirect()->route('mahasiswa.dashboard');
            }

            return redirect()->route('admin.dashboard');
        }

        return back()->withErrors([
            'email' => 'Email atau kata sandi yang Anda masukkan tidak sesuai.',
        ])->onlyInput('email');
    }

    public function showRegister()
    {
        if (Auth::user()?->hasActiveRole()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'initials' => 'nullable|string|max:50',
            'usia' => 'required|integer|min:15|max:40',
            'menarche_age' => 'nullable|integer|between:8,25',
            'gender' => 'required|in:L,P',
            'agama' => 'required|string',
            'prodi' => 'required|string',
            'fakultas' => 'nullable|string',
            'pendidikan_terakhir' => 'required|string',
            'tempat_tinggal' => ['nullable', 'string', 'in:'.implode(',', User::TEMPAT_TINGGAL_OPTIONS)],
            'pendidikan_terakhir_orang_tua' => 'nullable|string|max:100',
            'pekerjaan_orang_tua' => 'nullable|string|max:150',
            'nim' => 'nullable|string|max:20',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $initials = ($validated['initials'] ?? null) ?: collect(explode(' ', $validated['name']))->map(fn ($part) => substr($part, 0, 1))->join('');

        $user = User::create([
            'name' => $validated['name'],
            'initials' => $initials,
            'email' => $validated['email'],
            'nim' => ! empty($validated['nim']) ? strtoupper($validated['nim']) : ('MHS'.rand(1000, 9999)),
            'role' => 'mahasiswa',
            'usia' => $validated['usia'],
            'menarche_age' => $validated['menarche_age'] ?? null,
            'gender' => $validated['gender'],
            'agama' => $validated['agama'],
            'prodi' => $validated['prodi'],
            'fakultas' => $validated['fakultas'] ?? null,
            'pendidikan_terakhir' => $validated['pendidikan_terakhir'],
            'tempat_tinggal' => filled($validated['tempat_tinggal'] ?? null) ? trim((string) $validated['tempat_tinggal']) : null,
            'pendidikan_terakhir_orang_tua' => filled($validated['pendidikan_terakhir_orang_tua'] ?? null) ? trim((string) $validated['pendidikan_terakhir_orang_tua']) : null,
            'pekerjaan_orang_tua' => filled($validated['pekerjaan_orang_tua'] ?? null) ? trim((string) $validated['pekerjaan_orang_tua']) : null,
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'password' => Hash::make($validated['password']),
        ]);

        Auth::login($user);

        return redirect()->route('mahasiswa.dashboard')
            ->with('success', 'Akun berhasil dibuat! Selamat datang di Menu Utama SIKERA.');
    }

    public function showBiodata()
    {
        $user = Auth::user();
        if ($user->is_biodata_filled) {
            return redirect()->route('mahasiswa.dashboard');
        }

        return Inertia::render('Auth/Biodata', ['user' => $user]);
    }

    public function saveBiodata(UpdateBiodataRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->update($request->completedBiodata());

        return redirect()->route('mahasiswa.dashboard')
            ->with('success', 'Biodata berhasil disimpan!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar dari akun.');
    }

    public function forceLogout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'Sesi Anda telah diakhiri.');
    }
}
