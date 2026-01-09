<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Tenant;
use App\Services\CustomFieldService;
use Illuminate\Support\Facades\Log;

/**
 * TenantObserver
 *
 * Observer para manejar eventos del modelo Tenant.
 */
class TenantObserver
{
    public function __construct(
        protected CustomFieldService $customFieldService
    ) {}

    /**
     * Handle the Tenant "created" event.
     * Crea los campos personalizados del sistema para el nuevo tenant.
     */
    public function created(Tenant $tenant): void
    {
        try {
            $this->customFieldService->createSystemFields($tenant->id);

            Log::info('System fields created for new tenant', [
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create system fields for tenant', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle the Tenant "deleted" event.
     * Limpia datos relacionados cuando se elimina un tenant.
     */
    public function deleted(Tenant $tenant): void
    {
        Log::info('Tenant deleted', [
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->name,
        ]);
    }

    /**
     * Handle the Tenant "forceDeleted" event.
     */
    public function forceDeleted(Tenant $tenant): void
    {
        Log::warning('Tenant force deleted', [
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->name,
        ]);
    }
}
