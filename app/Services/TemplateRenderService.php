<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Template;

/**
 * TemplateRenderService
 *
 * Servicio para renderizar plantillas con variables.
 * Combina variables globales, del contacto y de la fila del Excel.
 */
class TemplateRenderService
{
    /**
     * Patrón para detectar variables {{VARIABLE}}
     */
    protected const VARIABLE_PATTERN = '/\{\{([A-Z0-9_]+)\}\}/';

    /**
     * Renderizar una plantilla con variables
     */
    public function render(Template $template, array $variables): array
    {
        return [
            'subject' => $this->renderText($template->subject_template, $variables),
            'body_html' => $this->renderHtml($template->body_html, $variables),
            'body_text' => $this->renderText($template->body_text ?? '', $variables),
        ];
    }

    /**
     * Renderizar para un recipient específico
     */
    public function renderForRecipient(CampaignRecipient $recipient): array
    {
        $campaign = $recipient->campaign;
        $template = $campaign->template;

        if (!$template) {
            throw new \InvalidArgumentException('Campaign has no template');
        }

        $variables = $this->buildVariablesForRecipient($recipient, $campaign);

        return $this->render($template, $variables);
    }

    /**
     * Renderizar para un contacto interno
     */
    public function renderForContact(Template $template, Contact $contact, array $globalVariables = []): array
    {
        $variables = $this->buildVariablesForContact($contact, $globalVariables);
        return $this->render($template, $variables);
    }

    /**
     * Construir el array de variables para un recipient
     */
    public function buildVariablesForRecipient(CampaignRecipient $recipient, Campaign $campaign): array
    {
        // Prioridad de variables (de menor a mayor prioridad):
        // 1. Variables globales de la campaña
        // 2. Variables del contacto (si existe)
        // 3. Variables de la fila (variables_fila)
        // 4. Datos estándar del recipient

        $variables = [];

        // 1. Variables globales de la campaña
        if ($campaign->variables_globales) {
            $variables = array_merge($variables, $campaign->variables_globales);
        }

        // 2. Variables del contacto
        if ($recipient->contact) {
            $contactVariables = $recipient->contact->getAllVariables();
            $variables = array_merge($variables, $contactVariables);
        }

        // 3. Variables de la fila
        if ($recipient->variables_fila) {
            $variables = array_merge($variables, $recipient->variables_fila);
        }

        // 4. Datos estándar del recipient (máxima prioridad)
        $variables['NOMBRE'] = $recipient->name ?? $variables['NOMBRE'] ?? '';
        $variables['EMAIL'] = $recipient->to_email;
        $variables['NIT'] = $recipient->nit ?? $variables['NIT'] ?? '';

        return $this->normalizeVariables($variables);
    }

    /**
     * Construir el array de variables para un contacto
     */
    public function buildVariablesForContact(Contact $contact, array $globalVariables = []): array
    {
        $variables = $globalVariables;

        // Agregar variables del contacto
        $contactVariables = $contact->getAllVariables();
        $variables = array_merge($variables, $contactVariables);

        return $this->normalizeVariables($variables);
    }

    /**
     * Normalizar variables (claves en mayúsculas)
     */
    protected function normalizeVariables(array $variables): array
    {
        $normalized = [];
        foreach ($variables as $key => $value) {
            $normalized[strtoupper($key)] = $value;
        }
        return $normalized;
    }

    /**
     * Renderizar texto plano con variables
     */
    public function renderText(string $text, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $placeholder = '{{' . strtoupper($key) . '}}';
            $safeValue = $this->sanitizeForText((string) $value);
            $text = str_replace($placeholder, $safeValue, $text);
        }

        return $text;
    }

    /**
     * Renderizar HTML con variables (sanitizado para prevenir XSS)
     */
    public function renderHtml(string $html, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $placeholder = '{{' . strtoupper($key) . '}}';
            $safeValue = $this->sanitizeForHtml((string) $value);
            $html = str_replace($placeholder, $safeValue, $html);
        }

        return $html;
    }

    /**
     * Sanitizar valor para inclusión en HTML
     */
    protected function sanitizeForHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Sanitizar valor para texto plano
     */
    protected function sanitizeForText(string $value): string
    {
        // Remover caracteres de control
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    }

    /**
     * Detectar variables en una plantilla
     */
    public function detectVariables(string $content): array
    {
        preg_match_all(self::VARIABLE_PATTERN, $content, $matches);
        return array_unique($matches[1] ?? []);
    }

    /**
     * Detectar todas las variables en una plantilla
     */
    public function detectAllVariables(Template $template): array
    {
        $variables = [];

        $variables = array_merge($variables, $this->detectVariables($template->subject_template ?? ''));
        $variables = array_merge($variables, $this->detectVariables($template->body_html ?? ''));
        $variables = array_merge($variables, $this->detectVariables($template->body_text ?? ''));

        return array_unique($variables);
    }

    /**
     * Validar que todas las variables requeridas estén presentes
     */
    public function validateVariables(array $detectedVariables, array $providedVariables): array
    {
        $missing = [];
        $provided = array_map('strtoupper', array_keys($providedVariables));

        foreach ($detectedVariables as $variable) {
            if (!in_array(strtoupper($variable), $provided)) {
                $missing[] = $variable;
            }
        }

        return $missing;
    }

    /**
     * Obtener preview de una plantilla con valores de ejemplo
     */
    public function getPreview(Template $template, array $sampleVariables = []): array
    {
        // Valores por defecto para preview
        $defaultValues = [
            'NOMBRE' => 'Juan Pérez',
            'EMAIL' => 'ejemplo@email.com',
            'NIT' => '900.123.456-7',
            'EMPRESA' => 'Empresa Ejemplo S.A.',
            'RESPONSABLE' => 'María García',
            'CIUDAD' => 'Bogotá',
            'TELEFONO' => '+57 300 123 4567',
            'PERIODO' => date('Y'),
        ];

        $variables = array_merge($defaultValues, $sampleVariables);

        return $this->render($template, $variables);
    }

    /**
     * Agregar tracking pixel a HTML
     */
    public function addTrackingPixel(string $html, string $trackingUrl): string
    {
        $pixel = sprintf(
            '<img src="%s" width="1" height="1" style="display:none;" alt="" />',
            htmlspecialchars($trackingUrl, ENT_QUOTES, 'UTF-8')
        );

        // Insertar antes del cierre de </body> si existe
        if (stripos($html, '</body>') !== false) {
            return str_ireplace('</body>', $pixel . '</body>', $html);
        }

        // Si no hay body, agregar al final
        return $html . $pixel;
    }

    /**
     * Reemplazar links para tracking
     */
    public function trackLinks(string $html, callable $urlGenerator): string
    {
        return preg_replace_callback(
            '/<a\s+([^>]*?)href=["\']([^"\']+)["\']([^>]*?)>/i',
            function ($matches) use ($urlGenerator) {
                $beforeHref = $matches[1];
                $originalUrl = $matches[2];
                $afterHref = $matches[3];

                // No trackear anclas o mailto
                if (str_starts_with($originalUrl, '#') ||
                    str_starts_with($originalUrl, 'mailto:') ||
                    str_starts_with($originalUrl, 'tel:')) {
                    return $matches[0];
                }

                $trackingUrl = $urlGenerator($originalUrl);
                return sprintf('<a %shref="%s"%s>', $beforeHref, $trackingUrl, $afterHref);
            },
            $html
        );
    }
}
