<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $routeUser = $this->route('user');
        $userId = $routeUser instanceof User ? $routeUser->id : $routeUser;
        $sometimes = $this->isMethod('PATCH') ? ['sometimes'] : [];

        return [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'initials' => ['nullable', 'string', 'max:50'],
            'email' => [...$sometimes, 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'nim' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nim')->ignore($userId)],
            'role' => [...$sometimes, 'required', Rule::in(User::ACTIVE_ROLES)],
            'usia' => ['nullable', 'integer', 'min:10', 'max:100'],
            'gender' => ['nullable', 'in:L,P'],
            'agama' => ['nullable', 'string', 'max:100'],
            'prodi' => ['nullable', 'string', 'max:255'],
            'fakultas' => ['nullable', 'string', 'max:255'],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:100'],
            'tempat_tinggal' => ['nullable', 'string', Rule::in(User::TEMPAT_TINGGAL_OPTIONS)],
            'pendidikan_terakhir_orang_tua' => ['nullable', 'string', 'max:100'],
            'pekerjaan_orang_tua' => ['nullable', 'string', 'max:150'],
            'points' => ['nullable', 'integer', 'min:0'],
            'is_biodata_filled' => ['nullable', 'boolean'],
            'pretest_completed' => ['nullable', 'boolean'],
            'posttest_completed' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pengguna wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email sudah terdaftar.',
            'nim.unique' => 'NIM sudah terdaftar pada pengguna lain.',
            'role.required' => 'Peran pengguna wajib dipilih.',
            'role.in' => 'Peran pengguna hanya boleh bernilai mahasiswa atau admin.',
            'password.min' => 'Kata sandi minimal terdiri dari 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ];
    }
}
