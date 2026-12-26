<?php

namespace App\Http\Requests;

use App\Models\LegalDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLegalDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        foreach (['type', 'title', 'version', 'description'] as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                $merged[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $routeDocument = $this->route('legalDocument');
        $ignoreId = $routeDocument instanceof LegalDocument ? $routeDocument->id : $routeDocument;
        $isPartial = $this->isMethod('PATCH');

        return [
            'type' => [
                'sometimes',
                'required',
                'string',
                Rule::in(LegalDocument::REQUIRED_TYPES),
                Rule::unique('legal_documents', 'type')->ignore($ignoreId),
            ],
            'title' => [
                ...($isPartial ? ['sometimes'] : []),
                'required',
                'string',
                'max:255',
            ],
            'version' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pdf_file' => [
                'nullable',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf,application/x-pdf',
                'max:20480',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Pilih jenis dokumen terlebih dahulu.',
            'type.in' => 'Jenis dokumen harus salah satu dari Syarat dan Ketentuan, Kebijakan Privasi, atau Lembar Informed Consent dan PSP.',
            'type.unique' => 'Dokumen untuk jenis tersebut sudah tersedia.',
            'title.required' => 'Judul dokumen wajib diisi.',
            'title.max' => 'Judul dokumen maksimal 255 karakter.',
            'version.max' => 'Versi dokumen maksimal 50 karakter.',
            'description.max' => 'Ringkasan dokumen maksimal 2.000 karakter.',
            'pdf_file.file' => 'Berkas PDF yang diunggah tidak valid.',
            'pdf_file.mimes' => 'Berkas dokumen harus berformat PDF (.pdf).',
            'pdf_file.mimetypes' => 'Berkas dokumen harus berformat PDF (.pdf).',
            'pdf_file.max' => 'Ukuran berkas PDF maksimal 20 MB.',
        ];
    }
}
