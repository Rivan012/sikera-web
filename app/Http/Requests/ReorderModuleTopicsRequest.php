<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderModuleTopicsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'topic_ids' => ['required', 'array', 'min:1'],
            'topic_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'topic_ids.required' => 'Daftar urutan subbab wajib dikirim.',
            'topic_ids.array' => 'Format urutan subbab tidak valid.',
            'topic_ids.min' => 'Daftar urutan subbab minimal berisi satu subbab.',
            'topic_ids.*.required' => 'Setiap item urutan harus berisi ID subbab yang valid.',
            'topic_ids.*.integer' => 'ID subbab harus berupa angka bulat.',
            'topic_ids.*.distinct' => 'ID subbab tidak boleh duplikat dalam daftar urutan.',
        ];
    }
}
