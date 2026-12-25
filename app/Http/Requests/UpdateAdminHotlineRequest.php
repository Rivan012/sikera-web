<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdminHotlineRequest extends FormRequest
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
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'category' => [...$sometimes, 'required', 'string', 'max:100'],
            'phone_number' => [...$sometimes, 'required', 'string', 'max:50'],
            'whatsapp_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'operating_hours' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama layanan rujukan wajib diisi.',
            'category.required' => 'Kategori layanan wajib diisi.',
            'phone_number.required' => 'Nomor telepon layanan wajib diisi.',
            'phone_number.max' => 'Nomor telepon maksimal 50 karakter.',
            'whatsapp_number.max' => 'Nomor WhatsApp maksimal 50 karakter.',
            'address.max' => 'Alamat layanan maksimal 500 karakter.',
            'operating_hours.max' => 'Jam operasional maksimal 255 karakter.',
            'description.max' => 'Deskripsi layanan maksimal 2.000 karakter.',
        ];
    }
}
