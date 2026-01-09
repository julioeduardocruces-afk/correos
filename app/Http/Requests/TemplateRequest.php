<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * TemplateRequest
 *
 * Validación para crear/actualizar plantillas.
 */
class TemplateRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'subject_template' => 'required|string|max:1000',
            'body_html' => 'required|string|max:500000', // 500KB max
            'body_text' => 'nullable|string|max:100000', // 100KB max
            'category' => 'nullable|string|max:100',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];

        // En actualización, campos son opcionales
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['name'] = 'sometimes|string|max:255';
            $rules['subject_template'] = 'sometimes|string|max:1000';
            $rules['body_html'] = 'sometimes|string|max:500000';
        }

        return $rules;
    }

    /**
     * Custom messages
     */
    public function messages(): array
    {
        return [
            'body_html.max' => 'The HTML body is too large. Maximum size is 500KB.',
            'subject_template.required' => 'The email subject is required.',
        ];
    }

    /**
     * Preparar datos - NO sanitizar HTML del body
     */
    protected function prepareForValidation(): void
    {
        // Solo sanitizar nombre y descripción, no el HTML
        if ($this->has('name')) {
            $this->merge([
                'name' => trim(strip_tags($this->input('name'))),
            ]);
        }

        if ($this->has('description')) {
            $this->merge([
                'description' => trim(strip_tags($this->input('description'))),
            ]);
        }

        // Purificar HTML pero permitir etiquetas seguras
        if ($this->has('body_html')) {
            $this->merge([
                'body_html' => $this->purifyHtml($this->input('body_html')),
            ]);
        }
    }

    /**
     * Purificar HTML permitiendo etiquetas seguras para email
     */
    protected function purifyHtml(string $html): string
    {
        // Etiquetas permitidas para emails
        $allowedTags = '<p><br><div><span><table><tr><td><th><thead><tbody><a><img>';
        $allowedTags .= '<strong><b><em><i><u><h1><h2><h3><h4><h5><h6>';
        $allowedTags .= '<ul><ol><li><blockquote><hr><style><head><body><html>';

        // Remover scripts y eventos
        $html = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html);
        $html = preg_replace('/\s+on\w+\s*=\s*["\'][^"\']*["\']/i', '', $html);
        $html = preg_replace('/\s+on\w+\s*=\s*[^\s>]+/i', '', $html);

        // Remover javascript: en hrefs
        $html = preg_replace('/href\s*=\s*["\']javascript:[^"\']*["\']/i', 'href="#"', $html);

        return $html;
    }
}
