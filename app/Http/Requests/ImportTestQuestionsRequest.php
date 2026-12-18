<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportTestQuestionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('overwrite')) {
            $parsed = filter_var($this->input('overwrite'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $updates['overwrite'] = $parsed;
            }
        }

        if ($this->has('default_module_target') && trim((string) $this->input('default_module_target')) === '') {
            $updates['default_module_target'] = null;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'excel_file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'overwrite' => ['nullable', 'boolean'],
            'default_module_target' => ['nullable', 'integer', 'exists:educational_modules,module_number'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'excel_file.required' => 'Pilih berkas Excel (.xlsx) terlebih dahulu.',
            'excel_file.file' => 'Berkas yang diunggah tidak valid.',
            'excel_file.mimes' => 'Berkas soal harus berformat Excel (.xlsx).',
            'excel_file.max' => 'Ukuran berkas Excel maksimal 10 MB.',
            'overwrite.boolean' => 'Pilihan perbarui soal duplikat harus bernilai benar atau salah.',
            'default_module_target.integer' => 'Nomor modul sasaran bawaan harus berupa angka bulat.',
            'default_module_target.exists' => 'Modul sasaran bawaan tidak ditemukan.',
        ];
    }

    public function shouldOverwrite(): bool
    {
        if (! $this->has('overwrite')) {
            return true;
        }

        return (bool) $this->boolean('overwrite');
    }
}
