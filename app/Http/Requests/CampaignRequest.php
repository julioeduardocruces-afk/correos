<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;

/**
 * CampaignRequest
 *
 * Validación para crear/actualizar campañas.
 */
class CampaignRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'template_id' => 'required|exists:templates,id',
            'sender_id' => 'required|exists:senders,id',
            'type' => 'required|string|in:' . implode(',', [
                Campaign::TYPE_EXCEL,
                Campaign::TYPE_INTERNAL,
                Campaign::TYPE_MIXED,
            ]),
            'variables_globales' => 'nullable|array',
            'variables_globales.*' => 'nullable|string|max:1000',
            'list_ids' => 'nullable|array',
            'list_ids.*' => 'integer|exists:lists,id',
            'scheduled_at' => 'nullable|date|after:now',
            'track_opens' => 'boolean',
            'track_clicks' => 'boolean',
            'save_contacts_from_excel' => 'boolean',
        ];

        // Si es tipo contactos internos, list_ids es requerido
        if ($this->input('type') === Campaign::TYPE_INTERNAL) {
            $rules['list_ids'] = 'required|array|min:1';
        }

        // En actualización
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['name'] = 'sometimes|string|max:255';
            $rules['template_id'] = 'sometimes|exists:templates,id';
            $rules['sender_id'] = 'sometimes|exists:senders,id';
            $rules['type'] = 'sometimes|string|in:' . implode(',', [
                Campaign::TYPE_EXCEL,
                Campaign::TYPE_INTERNAL,
                Campaign::TYPE_MIXED,
            ]);
        }

        return $rules;
    }

    /**
     * Custom messages
     */
    public function messages(): array
    {
        return [
            'template_id.exists' => 'The selected template does not exist.',
            'sender_id.exists' => 'The selected sender does not exist.',
            'list_ids.required' => 'At least one contact list must be selected for internal contact campaigns.',
            'scheduled_at.after' => 'The scheduled date must be in the future.',
        ];
    }

    /**
     * Preparar datos
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Normalizar variables globales
        if ($this->has('variables_globales') && is_array($this->input('variables_globales'))) {
            $variables = [];
            foreach ($this->input('variables_globales') as $key => $value) {
                $variables[strtoupper($key)] = $value;
            }
            $this->merge(['variables_globales' => $variables]);
        }
    }
}
