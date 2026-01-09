<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Tenant;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trait BelongsToTenant
 *
 * Este trait proporciona funcionalidad multi-tenant a los modelos.
 * Incluye el scope global para filtrar automáticamente por tenant_id
 * y prevenir acceso a datos de otros tenants.
 */
trait BelongsToTenant
{
    /**
     * Boot del trait - registra el scope global de tenant
     */
    protected static function bootBelongsToTenant(): void
    {
        // Aplicar scope global para filtrar por tenant
        static::addGlobalScope(new TenantScope());

        // Al crear, asignar automáticamente el tenant_id actual
        static::creating(function ($model) {
            if (empty($model->tenant_id)) {
                $tenantId = app('current_tenant_id');
                if ($tenantId) {
                    $model->tenant_id = $tenantId;
                }
            }
        });
    }

    /**
     * Relación con el tenant
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Scope para filtrar por tenant específico
     */
    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Verificar si el modelo pertenece al tenant actual
     */
    public function belongsToCurrentTenant(): bool
    {
        $currentTenantId = app('current_tenant_id');
        return $currentTenantId && $this->tenant_id === $currentTenantId;
    }
}
