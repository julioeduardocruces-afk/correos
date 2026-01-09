<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * CustomFieldDefinition Model
 *
 * Define las variables personalizadas que cada tenant puede crear.
 * Estas variables se usan en plantillas con sintaxis {{VARIABLE}}.
 */
class CustomFieldDefinition extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes;

    protected $table = 'custom_fields_definitions';

    protected $fillable = [
        'tenant_id',
        'name',
        'label',
        'type',
        'options',
        'required',
        'default_value',
        'min_length',
        'max_length',
        'validation_regex',
        'validation_message',
        'description',
        'sort_order',
        'is_active',
        'show_in_list',
        'is_system',
    ];

    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
        'min_length' => 'integer',
        'max_length' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'show_in_list' => 'boolean',
        'is_system' => 'boolean',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const TYPE_TEXT = 'text';
    public const TYPE_NUMBER = 'number';
    public const TYPE_EMAIL = 'email';
    public const TYPE_PHONE = 'phone';
    public const TYPE_DATE = 'date';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_URL = 'url';
    public const TYPE_TEXTAREA = 'textarea';
    public const TYPE_SELECT = 'select';
    public const TYPE_BOOLEAN = 'boolean';

    public const TYPES = [
        self::TYPE_TEXT,
        self::TYPE_NUMBER,
        self::TYPE_EMAIL,
        self::TYPE_PHONE,
        self::TYPE_DATE,
        self::TYPE_DATETIME,
        self::TYPE_URL,
        self::TYPE_TEXTAREA,
        self::TYPE_SELECT,
        self::TYPE_BOOLEAN,
    ];

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeRequired($query)
    {
        return $query->where('required', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function scopeShowInList($query)
    {
        return $query->where('show_in_list', true);
    }

    public function scopeByName($query, string $name)
    {
        return $query->where('name', strtoupper($name));
    }

    /* ==================== MUTATORS ==================== */

    /**
     * Asegurar que el nombre siempre esté en mayúsculas
     */
    public function setNameAttribute($value): void
    {
        $this->attributes['name'] = strtoupper(trim($value));
    }

    /* ==================== MÉTODOS DE VALIDACIÓN ==================== */

    /**
     * Validar un valor según las reglas del campo
     *
     * @param mixed $value
     * @return array ['valid' => bool, 'message' => string|null]
     */
    public function validateValue($value): array
    {
        // Si es requerido y está vacío
        if ($this->required && ($value === null || $value === '')) {
            return [
                'valid' => false,
                'message' => $this->validation_message ?? "El campo {$this->label} es requerido.",
            ];
        }

        // Si no es requerido y está vacío, es válido
        if ($value === null || $value === '') {
            return ['valid' => true, 'message' => null];
        }

        // Validar por tipo
        $typeValidation = $this->validateByType($value);
        if (!$typeValidation['valid']) {
            return $typeValidation;
        }

        // Validar longitud
        if ($this->min_length && strlen((string) $value) < $this->min_length) {
            return [
                'valid' => false,
                'message' => "El campo {$this->label} debe tener al menos {$this->min_length} caracteres.",
            ];
        }

        if ($this->max_length && strlen((string) $value) > $this->max_length) {
            return [
                'valid' => false,
                'message' => "El campo {$this->label} no puede exceder {$this->max_length} caracteres.",
            ];
        }

        // Validar regex personalizada
        if ($this->validation_regex) {
            if (!preg_match($this->validation_regex, (string) $value)) {
                return [
                    'valid' => false,
                    'message' => $this->validation_message ?? "El campo {$this->label} tiene un formato inválido.",
                ];
            }
        }

        return ['valid' => true, 'message' => null];
    }

    /**
     * Validar según el tipo de campo
     */
    protected function validateByType($value): array
    {
        $stringValue = (string) $value;

        switch ($this->type) {
            case self::TYPE_EMAIL:
                if (!filter_var($stringValue, FILTER_VALIDATE_EMAIL)) {
                    return [
                        'valid' => false,
                        'message' => "El campo {$this->label} debe ser un email válido.",
                    ];
                }
                break;

            case self::TYPE_NUMBER:
                if (!is_numeric($value)) {
                    return [
                        'valid' => false,
                        'message' => "El campo {$this->label} debe ser un número.",
                    ];
                }
                break;

            case self::TYPE_URL:
                if (!filter_var($stringValue, FILTER_VALIDATE_URL)) {
                    return [
                        'valid' => false,
                        'message' => "El campo {$this->label} debe ser una URL válida.",
                    ];
                }
                break;

            case self::TYPE_DATE:
                if (!strtotime($stringValue)) {
                    return [
                        'valid' => false,
                        'message' => "El campo {$this->label} debe ser una fecha válida.",
                    ];
                }
                break;

            case self::TYPE_SELECT:
                if ($this->options && !in_array($value, $this->options)) {
                    return [
                        'valid' => false,
                        'message' => "El valor seleccionado para {$this->label} no es válido.",
                    ];
                }
                break;

            case self::TYPE_BOOLEAN:
                if (!in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                    return [
                        'valid' => false,
                        'message' => "El campo {$this->label} debe ser verdadero o falso.",
                    ];
                }
                break;
        }

        return ['valid' => true, 'message' => null];
    }

    /**
     * Obtener el placeholder para la variable en plantillas
     */
    public function getPlaceholder(): string
    {
        return '{{' . $this->name . '}}';
    }

    /**
     * Verificar si el campo puede ser eliminado
     */
    public function canBeDeleted(): bool
    {
        return !$this->is_system;
    }
}
