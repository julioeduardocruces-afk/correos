<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SanitizeInput
 *
 * Middleware que sanitiza inputs para prevenir XSS y otros ataques.
 */
class SanitizeInput
{
    /**
     * Campos que no deben ser sanitizados (por ejemplo, HTML de plantillas)
     */
    protected array $except = [
        'body_html',
        'body_text',
        'password',
        'password_confirmation',
        'current_password',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->all();

        $sanitized = $this->sanitizeArray($input);

        $request->merge($sanitized);

        return $next($request);
    }

    /**
     * Sanitizar un array recursivamente
     */
    protected function sanitizeArray(array $array, string $prefix = ''): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $fullKey = $prefix ? "{$prefix}.{$key}" : $key;

            if (is_array($value)) {
                $result[$key] = $this->sanitizeArray($value, $fullKey);
            } elseif (is_string($value)) {
                $result[$key] = $this->shouldSanitize($fullKey)
                    ? $this->sanitizeString($value)
                    : $value;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Verificar si un campo debe ser sanitizado
     */
    protected function shouldSanitize(string $key): bool
    {
        // Extraer el nombre del campo sin prefijos de array
        $fieldName = preg_replace('/\.\d+\./', '.*.', $key);

        foreach ($this->except as $except) {
            if ($except === $key || $except === $fieldName || str_ends_with($key, ".{$except}")) {
                return false;
            }
        }

        return true;
    }

    /**
     * Sanitizar un string
     */
    protected function sanitizeString(string $value): string
    {
        // Remover null bytes
        $value = str_replace(chr(0), '', $value);

        // Trim espacios
        $value = trim($value);

        // Convertir caracteres especiales HTML a entidades
        // pero permitir algunos caracteres comunes
        $value = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);

        // Decodificar entidades que son seguras
        $value = str_replace(
            ['&amp;', '&#039;', '&quot;'],
            ['&', "'", '"'],
            $value
        );

        return $value;
    }
}
