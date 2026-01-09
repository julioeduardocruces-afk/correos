<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TenantMiddleware
 *
 * Middleware que identifica y establece el tenant actual basado en:
 * 1. Header X-Tenant-ID (UUID)
 * 2. Subdominio
 * 3. Usuario autenticado
 *
 * Garantiza el aislamiento de datos entre tenants.
 */
class TenantMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolveTenant($request);

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'error' => 'Tenant not found or inactive',
                'code' => 'TENANT_NOT_FOUND',
            ], 404);
        }

        if (!$tenant->isActive()) {
            return response()->json([
                'success' => false,
                'error' => 'Tenant is suspended or inactive',
                'code' => 'TENANT_INACTIVE',
            ], 403);
        }

        // Establecer el tenant actual en el contenedor
        app()->instance('current_tenant', $tenant);
        app()->instance('current_tenant_id', $tenant->id);

        // Agregar tenant al request para fácil acceso
        $request->merge(['_tenant' => $tenant]);

        return $next($request);
    }

    /**
     * Resolver el tenant desde la request
     */
    protected function resolveTenant(Request $request): ?Tenant
    {
        // 1. Intentar desde header X-Tenant-ID (para APIs)
        $tenantUuid = $request->header('X-Tenant-ID');
        if ($tenantUuid) {
            return $this->findTenantByUuid($tenantUuid);
        }

        // 2. Intentar desde el usuario autenticado
        $user = $request->user();
        if ($user && $user->tenant_id) {
            return Tenant::find($user->tenant_id);
        }

        // 3. Intentar desde subdominio
        $host = $request->getHost();
        $tenant = $this->findTenantByDomain($host);
        if ($tenant) {
            return $tenant;
        }

        // 4. Intentar desde slug en la URL
        $slug = $request->route('tenant');
        if ($slug) {
            return $this->findTenantBySlug($slug);
        }

        return null;
    }

    /**
     * Buscar tenant por UUID
     */
    protected function findTenantByUuid(string $uuid): ?Tenant
    {
        // Validar formato UUID para prevenir inyección
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
            return null;
        }

        return Tenant::where('uuid', $uuid)->first();
    }

    /**
     * Buscar tenant por dominio
     */
    protected function findTenantByDomain(string $domain): ?Tenant
    {
        // Sanitizar dominio
        $domain = strtolower(trim($domain));
        $domain = preg_replace('/[^a-z0-9\.\-]/', '', $domain);

        return Tenant::where('domain', $domain)->first();
    }

    /**
     * Buscar tenant por slug
     */
    protected function findTenantBySlug(string $slug): ?Tenant
    {
        // Sanitizar slug
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9\-]/', '', $slug);

        return Tenant::where('slug', $slug)->first();
    }
}
