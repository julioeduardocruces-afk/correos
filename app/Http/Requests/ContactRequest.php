<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Contact;
use Illuminate\Validation\Rule;

/**
 * ContactRequest
 *
 * Validación para crear/actualizar contactos.
 */
class ContactRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $contactId = $this->route('contact')?->id;
        $tenantId = app('current_tenant_id');

        // Regla de unicidad de email scoped por tenant
        $uniqueEmailRule = Rule::unique('contacts', 'email')
            ->where('tenant_id', $tenantId);

        if ($contactId) {
            $uniqueEmailRule->ignore($contactId);
        }

        $rules = [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email:rfc,dns',
                'max:255',
                $uniqueEmailRule,
            ],
            'nit' => 'nullable|string|max:50',
            'custom_fields' => 'nullable|array',
            'custom_fields.*' => 'nullable|string|max:1000',
            'status' => 'nullable|string|in:' . implode(',', [
                Contact::STATUS_ACTIVE,
                Contact::STATUS_BOUNCED,
                Contact::STATUS_UNSUBSCRIBED,
                Contact::STATUS_COMPLAINED,
                Contact::STATUS_INVALID,
            ]),
        ];

        // En actualización, campos son opcionales
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['name'] = 'sometimes|string|max:255';
            $rules['email'] = [
                'sometimes',
                'email:rfc,dns',
                'max:255',
                $uniqueEmailRule,
            ];
        }

        return $rules;
    }

    /**
     * Custom messages
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'A contact with this email already exists.',
            'email.email' => 'Please provide a valid email address.',
        ];
    }

    /**
     * Preparar datos
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->has('email')) {
            $this->merge([
                'email' => strtolower(trim($this->input('email'))),
            ]);
        }

        // Normalizar keys de custom_fields a mayúsculas
        if ($this->has('custom_fields') && is_array($this->input('custom_fields'))) {
            $customFields = [];
            foreach ($this->input('custom_fields') as $key => $value) {
                $customFields[strtoupper($key)] = $value;
            }
            $this->merge(['custom_fields' => $customFields]);
        }
    }
}
