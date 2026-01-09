<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * SenderRequest
 *
 * Validación para crear/actualizar remitentes.
 */
class SenderRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255',
            'reply_to' => 'nullable|email:rfc|max:255',
            'auth_type' => 'required|string|in:smtp,oauth2',

            // SMTP config
            'smtp_host' => 'required_if:auth_type,smtp|nullable|string|max:255',
            'smtp_port' => 'required_if:auth_type,smtp|nullable|integer|min:1|max:65535',
            'smtp_username' => 'required_if:auth_type,smtp|nullable|string|max:255',
            'smtp_password' => 'required_if:auth_type,smtp|nullable|string|max:500',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',

            // OAuth config
            'oauth_provider' => 'required_if:auth_type,oauth2|nullable|string|in:google,microsoft',
            'oauth_client_id' => 'required_if:auth_type,oauth2|nullable|string|max:500',
            'oauth_client_secret' => 'required_if:auth_type,oauth2|nullable|string|max:500',

            // Límites
            'daily_limit' => 'nullable|integer|min:1|max:10000',
            'rate_limit_per_minute' => 'nullable|integer|min:1|max:1000',
        ];

        // En actualización
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['name'] = 'sometimes|string|max:255';
            $rules['email'] = 'sometimes|email:rfc|max:255';
            $rules['auth_type'] = 'sometimes|string|in:smtp,oauth2';

            // Hacer opcionales los campos SMTP/OAuth
            $rules['smtp_host'] = 'nullable|string|max:255';
            $rules['smtp_port'] = 'nullable|integer|min:1|max:65535';
            $rules['smtp_username'] = 'nullable|string|max:255';
            $rules['smtp_password'] = 'nullable|string|max:500';
            $rules['oauth_provider'] = 'nullable|string|in:google,microsoft';
            $rules['oauth_client_id'] = 'nullable|string|max:500';
            $rules['oauth_client_secret'] = 'nullable|string|max:500';
        }

        return $rules;
    }

    /**
     * Custom messages
     */
    public function messages(): array
    {
        return [
            'smtp_host.required_if' => 'SMTP host is required for SMTP authentication.',
            'smtp_port.required_if' => 'SMTP port is required for SMTP authentication.',
            'smtp_username.required_if' => 'SMTP username is required for SMTP authentication.',
            'smtp_password.required_if' => 'SMTP password is required for SMTP authentication.',
            'oauth_provider.required_if' => 'OAuth provider is required for OAuth2 authentication.',
            'oauth_client_id.required_if' => 'OAuth client ID is required for OAuth2 authentication.',
            'oauth_client_secret.required_if' => 'OAuth client secret is required for OAuth2 authentication.',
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

        if ($this->has('reply_to') && $this->input('reply_to')) {
            $this->merge([
                'reply_to' => strtolower(trim($this->input('reply_to'))),
            ]);
        }
    }
}
