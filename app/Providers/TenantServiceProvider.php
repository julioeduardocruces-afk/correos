<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * TenantServiceProvider
 *
 * Proveedor de servicios para la funcionalidad multi-tenant.
 */
class TenantServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Registrar el tenant actual como singleton
        $this->app->singleton('current_tenant', function () {
            return null;
        });

        $this->app->singleton('current_tenant_id', function () {
            return null;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Macro para verificar si hay un tenant activo
        \Illuminate\Support\Facades\Request::macro('hasTenant', function () {
            return app('current_tenant_id') !== null;
        });

        // Macro para obtener el tenant actual
        \Illuminate\Support\Facades\Request::macro('tenant', function () {
            return app('current_tenant');
        });
    }
}
