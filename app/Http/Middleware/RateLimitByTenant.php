<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * RateLimitByTenant
 *
 * Middleware que aplica rate limiting por tenant.
 */
class RateLimitByTenant
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $limiterName = 'api'): Response
    {
        $key = $this->resolveRequestSignature($request, $limiterName);

        if (RateLimiter::tooManyAttempts($key, $this->getMaxAttempts($limiterName))) {
            return $this->buildTooManyAttemptsResponse($key);
        }

        RateLimiter::hit($key, $this->getDecayMinutes($limiterName) * 60);

        $response = $next($request);

        return $this->addHeaders(
            $response,
            $key,
            RateLimiter::retriesLeft($key, $this->getMaxAttempts($limiterName))
        );
    }

    /**
     * Generar la firma única para el rate limiting
     */
    protected function resolveRequestSignature(Request $request, string $limiterName): string
    {
        $tenantId = app('current_tenant_id') ?? 'no-tenant';
        $userId = $request->user()?->id ?? 'guest';

        return sha1(implode('|', [
            $limiterName,
            $tenantId,
            $userId,
            $request->ip(),
        ]));
    }

    /**
     * Obtener máximo de intentos según el tipo de limiter
     */
    protected function getMaxAttempts(string $limiterName): int
    {
        return match ($limiterName) {
            'api' => 60,
            'login' => 5,
            'upload' => 10,
            'email' => 100,
            default => 60,
        };
    }

    /**
     * Obtener minutos de decay
     */
    protected function getDecayMinutes(string $limiterName): int
    {
        return match ($limiterName) {
            'login' => 15,
            default => 1,
        };
    }

    /**
     * Construir respuesta de demasiados intentos
     */
    protected function buildTooManyAttemptsResponse(string $key): Response
    {
        $retryAfter = RateLimiter::availableIn($key);

        return response()->json([
            'success' => false,
            'error' => 'Too many requests. Please slow down.',
            'code' => 'RATE_LIMIT_EXCEEDED',
            'retry_after' => $retryAfter,
        ], 429)->withHeaders([
            'Retry-After' => $retryAfter,
            'X-RateLimit-Remaining' => 0,
        ]);
    }

    /**
     * Agregar headers de rate limit a la respuesta
     */
    protected function addHeaders(Response $response, string $key, int $remainingAttempts): Response
    {
        $response->headers->set('X-RateLimit-Remaining', (string) $remainingAttempts);

        return $response;
    }
}
