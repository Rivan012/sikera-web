<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdminPosterRequest extends FormRequest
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
        $sometimes = $this->isMethod('PATCH') ? ['sometimes'] : [];

        return [
            'title' => [...$sometimes, 'required', 'string', 'max:255'],
            'category' => [...$sometimes, 'required', 'string', 'max:255'],
            'caption' => [...$sometimes, 'required', 'string'],
            'share_text' => ['nullable', 'string'],
            'image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul poster wajib diisi.',
            'category.required' => 'Kategori poster wajib diisi.',
            'caption.required' => 'Ringkasan pesan edukasi poster wajib diisi.',
            'image_file.image' => 'Berkas poster harus berupa gambar.',
            'image_file.mimes' => 'Format gambar poster harus JPG, JPEG, PNG, atau WEBP.',
            'image_file.max' => 'Ukuran gambar poster maksimal 5 MB.',
        ];
    }
}
