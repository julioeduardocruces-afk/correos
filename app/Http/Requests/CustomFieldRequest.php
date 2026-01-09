<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CustomFieldDefinition;

/**
 * CustomFieldRequest
 *
 * Validación para crear/actualizar campos personalizados.
 */
class CustomFieldRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Z0-9_]+$/',
            ],
            'label' => 'required|string|max:255',
            'type' => 'required|string|in:' . implode(',', CustomFieldDefinition::TYPES),
            'options' => 'nullable|array',
            'options.*' => 'string|max:255',
            'required' => 'boolean',
            'default_value' => 'nullable|string|max:1000',
            'min_length' => 'nullable|integer|min:0|max:10000',
            'max_length' => 'nullable|integer|min:1|max:10000',
            'validation_regex' => 'nullable|string|max:500',
            'validation_message' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'show_in_list' => 'boolean',
        ];

        // En actualización, name es opcional
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['name'] = [
                'sometimes',
                'string',
                'max:100',
                'regex:/^[A-Z0-9_]+$/',
            ];
            $rules['label'] = 'sometimes|string|max:255';
            $rules['type'] = 'sometimes|string|in:' . implode(',', CustomFieldDefinition::TYPES);
        }

        return $rules;
    }

    /**
     * Custom messages
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'The name must contain only uppercase letters, numbers and underscores.',
            'type.in' => 'Invalid field type. Allowed: ' . implode(', ', CustomFieldDefinition::TYPES),
        ];
    }

    /**
     * Preparar datos
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->has('name')) {
            $this->merge([
                'name' => strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $this->input('name'))),
            ]);
        }
    }
}
