<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdminRatingRequest extends FormRequest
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
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Nilai rating wajib diisi.',
            'rating.integer' => 'Nilai rating harus berupa angka bulat antara 1 sampai 5.',
            'rating.min' => 'Nilai rating minimal 1.',
            'rating.max' => 'Nilai rating maksimal 5.',
        ];
    }
}
