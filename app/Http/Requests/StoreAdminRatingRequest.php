<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdminRatingRequest extends FormRequest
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
        return [
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereIn('role', User::ACTIVE_ROLES),
            ],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pengguna wajib dipilih.',
            'user_id.integer' => 'ID pengguna tidak valid.',
            'user_id.exists' => 'Pengguna aktif yang dipilih tidak ditemukan.',
            'rating.required' => 'Nilai rating wajib diisi.',
            'rating.integer' => 'Nilai rating harus berupa angka bulat antara 1 sampai 5.',
            'rating.min' => 'Nilai rating minimal 1.',
            'rating.max' => 'Nilai rating maksimal 5.',
        ];
    }
}
