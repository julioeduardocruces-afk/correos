<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Support\Str;

/**
 * Trait HasUuid
 *
 * Proporciona generación automática de UUID para modelos.
 */
trait HasUuid
{
    /**
     * Boot del trait - genera UUID automáticamente al crear
     */
    protected static function bootHasUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Obtener la clave de ruta para el modelo (usa UUID en lugar de ID)
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Scope para buscar por UUID
     */
    public function scopeByUuid($query, string $uuid)
    {
        return $query->where('uuid', $uuid);
    }
}
