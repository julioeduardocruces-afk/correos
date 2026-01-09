<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * EnsureTenantAccess
 *
 * Middleware que verifica que el usuario pertenece al tenant actual.
 * Debe usarse después de TenantMiddleware y la autenticación.
 */
class EnsureTenantAccess
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $currentTenantId = app('current_tenant_id');

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'Authentication required',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        if (!$currentTenantId) {
            return response()->json([
                'success' => false,
                'error' => 'Tenant context required',
                'code' => 'TENANT_REQUIRED',
            ], 400);
        }

        // Verificar que el usuario pertenece al tenant
        if ($user->tenant_id !== $currentTenantId) {
            // Log de intento de acceso no autorizado
            \Log::warning('Unauthorized tenant access attempt', [
                'user_id' => $user->id,
                'user_tenant_id' => $user->tenant_id,
                'attempted_tenant_id' => $currentTenantId,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Access denied to this tenant',
                'code' => 'TENANT_ACCESS_DENIED',
            ], 403);
        }

        // Verificar que el usuario está activo
        if (!$user->isActive()) {
            return response()->json([
                'success' => false,
                'error' => 'User account is inactive',
                'code' => 'USER_INACTIVE',
            ], 403);
        }

        return $next($request);
    }
}
