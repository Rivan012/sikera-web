<?php

namespace App\Http\Requests;

use App\Models\LegalDocument;
use Illuminate\Foundation\Http\FormRequest;

class StoreLegalConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasActiveRole() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $agreedTypes = $this->input('agreed_types');
        if (! is_array($agreedTypes)) {
            return;
        }

        $typeToField = [
            LegalDocument::TYPE_TERMS_CONDITIONS => 'agree_terms_conditions',
            LegalDocument::TYPE_PRIVACY_POLICY => 'agree_privacy_policy',
            LegalDocument::TYPE_INFORMED_CONSENT_PSP => 'agree_informed_consent_psp',
        ];

        $merged = [];
        foreach ($typeToField as $type => $field) {
            if (! $this->exists($field)) {
                $merged[$field] = in_array($type, $agreedTypes, true);
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'agree_terms_conditions' => ['required', 'accepted'],
            'agree_privacy_policy' => ['required', 'accepted'],
            'agree_informed_consent_psp' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'agree_terms_conditions.required' => 'Anda wajib menyetujui Syarat dan Ketentuan.',
            'agree_terms_conditions.accepted' => 'Anda wajib menyetujui Syarat dan Ketentuan.',
            'agree_privacy_policy.required' => 'Anda wajib menyetujui Kebijakan Privasi.',
            'agree_privacy_policy.accepted' => 'Anda wajib menyetujui Kebijakan Privasi.',
            'agree_informed_consent_psp.required' => 'Anda wajib menyetujui Lembar Informed Consent dan PSP.',
            'agree_informed_consent_psp.accepted' => 'Anda wajib menyetujui Lembar Informed Consent dan PSP.',
        ];
    }
}
