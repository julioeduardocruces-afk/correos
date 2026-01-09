<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * BaseFormRequest
 *
 * Base para todas las Form Requests de la API.
 * Maneja respuestas de error en formato JSON.
 */
abstract class BaseFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'code' => 'VALIDATION_ERROR',
                'errors' => $validator->errors()->toArray(),
            ], 422)
        );
    }

    /**
     * Sanitizar string para prevenir XSS
     */
    protected function sanitizeString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        $value = strip_tags($value);

        return $value;
    }

    /**
     * Preparar datos antes de validación
     */
    protected function prepareForValidation(): void
    {
        // Sanitizar campos de texto común
        $sanitizeFields = ['name', 'description', 'subject', 'label'];

        foreach ($sanitizeFields as $field) {
            if ($this->has($field)) {
                $this->merge([
                    $field => $this->sanitizeString($this->input($field)),
                ]);
            }
        }
    }
}
