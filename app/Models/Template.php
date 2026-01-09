<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Template Model
 *
 * Representa una plantilla de correo con variables personalizables.
 * Las variables usan sintaxis {{VARIABLE}}.
 */
class Template extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'created_by',
        'name',
        'description',
        'subject_template',
        'body_html',
        'body_text',
        'category',
        'tags',
        'is_active',
        'is_default',
        'usage_count',
        'detected_variables',
        'preview_text',
        'thumbnail_path',
    ];

    protected $casts = [
        'tags' => 'array',
        'detected_variables' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'usage_count' => 'integer',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== RELACIONES ==================== */

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeSearch($query, string $search)
    {
        $search = '%' . $search . '%';
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', $search)
              ->orWhere('description', 'like', $search)
              ->orWhere('subject_template', 'like', $search);
        });
    }

    /* ==================== MÉTODOS DE VARIABLES ==================== */

    /**
     * Detectar y extraer todas las variables de la plantilla
     * Busca patrones como {{VARIABLE}}
     */
    public function detectVariables(): array
    {
        $pattern = '/\{\{([A-Z0-9_]+)\}\}/';
        $variables = [];

        // Extraer del asunto
        preg_match_all($pattern, $this->subject_template ?? '', $subjectMatches);
        $variables = array_merge($variables, $subjectMatches[1] ?? []);

        // Extraer del cuerpo HTML
        preg_match_all($pattern, $this->body_html ?? '', $htmlMatches);
        $variables = array_merge($variables, $htmlMatches[1] ?? []);

        // Extraer del cuerpo texto
        preg_match_all($pattern, $this->body_text ?? '', $textMatches);
        $variables = array_merge($variables, $textMatches[1] ?? []);

        return array_unique($variables);
    }

    /**
     * Actualizar el cache de variables detectadas
     */
    public function refreshDetectedVariables(): void
    {
        $this->update([
            'detected_variables' => $this->detectVariables(),
        ]);
    }

    /**
     * Obtener las variables requeridas (definidas como required en custom_fields)
     */
    public function getRequiredVariables(): array
    {
        $detected = $this->detected_variables ?? $this->detectVariables();
        $requiredFields = CustomFieldDefinition::required()
            ->pluck('name')
            ->toArray();

        return array_intersect($detected, $requiredFields);
    }

    /**
     * Verificar si la plantilla tiene todas las variables necesarias
     * para un conjunto de datos
     */
    public function validateVariablesForData(array $data): array
    {
        $detected = $this->detected_variables ?? $this->detectVariables();
        $missing = [];

        foreach ($detected as $variable) {
            if (!isset($data[$variable]) || $data[$variable] === null || $data[$variable] === '') {
                $missing[] = $variable;
            }
        }

        return $missing;
    }

    /**
     * Renderizar el asunto con las variables proporcionadas
     */
    public function renderSubject(array $variables): string
    {
        return $this->replaceVariables($this->subject_template, $variables);
    }

    /**
     * Renderizar el cuerpo HTML con las variables proporcionadas
     */
    public function renderBodyHtml(array $variables): string
    {
        return $this->replaceVariables($this->body_html, $variables);
    }

    /**
     * Renderizar el cuerpo texto con las variables proporcionadas
     */
    public function renderBodyText(array $variables): string
    {
        return $this->replaceVariables($this->body_text ?? '', $variables);
    }

    /**
     * Reemplazar variables en un texto
     */
    protected function replaceVariables(string $text, array $variables): string
    {
        foreach ($variables as $key => $value) {
            // Sanitizar el valor para prevenir XSS
            $safeValue = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            $text = str_replace('{{' . strtoupper($key) . '}}', $safeValue, $text);
        }

        return $text;
    }

    /**
     * Generar texto de preview (primeras líneas sin HTML)
     */
    public function generatePreviewText(int $length = 150): string
    {
        $text = strip_tags($this->body_html ?? '');
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        if (strlen($text) > $length) {
            $text = substr($text, 0, $length) . '...';
        }

        return $text;
    }

    /**
     * Incrementar contador de uso
     */
    public function incrementUsageCount(): void
    {
        $this->increment('usage_count');
    }

    /**
     * Clonar la plantilla
     */
    public function duplicate(string $newName = null): self
    {
        $clone = $this->replicate(['uuid', 'usage_count', 'created_at', 'updated_at']);
        $clone->name = $newName ?? $this->name . ' (copia)';
        $clone->is_default = false;
        $clone->save();

        return $clone;
    }
}
