<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateModuleBannerRequest extends FormRequest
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
            'banner_mode' => ['nullable', 'string', 'in:auto,upload,url'],
            'banner_image' => ['nullable', 'string', 'max:500'],
            'banner_file' => ['nullable', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:5120'],
            'banner_theme' => ['nullable', 'string', 'in:teal,amber,rose,indigo,emerald,purple'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'banner_mode.in' => 'Mode banner harus salah satu dari auto, upload, atau url.',
            'banner_file.mimes' => 'Berkas banner harus berformat JPEG, PNG, JPG, GIF, SVG, atau WEBP.',
            'banner_file.max' => 'Ukuran berkas banner maksimal 5 MB.',
            'banner_theme.in' => 'Tema banner tidak valid.',
        ];
    }
}
