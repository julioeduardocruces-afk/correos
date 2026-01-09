<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Tenant;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * AuthController
 *
 * Controlador para autenticación de usuarios.
 */
class AuthController extends BaseController
{
    /**
     * Login de usuario
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'tenant_id' => 'required|string', // UUID del tenant
        ]);

        // Rate limiting
        $key = 'login:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return $this->error(
                "Too many login attempts. Please try again in {$seconds} seconds.",
                'RATE_LIMIT_EXCEEDED',
                429
            );
        }

        // Buscar tenant
        $tenant = Tenant::where('uuid', $request->input('tenant_id'))->first();
        if (!$tenant || !$tenant->isActive()) {
            RateLimiter::hit($key, 300);
            return $this->error('Invalid credentials', 'INVALID_CREDENTIALS', 401);
        }

        // Buscar usuario sin el scope de tenant
        $user = User::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('email', strtolower($request->input('email')))
            ->first();

        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            RateLimiter::hit($key, 300);
            return $this->error('Invalid credentials', 'INVALID_CREDENTIALS', 401);
        }

        if (!$user->isActive()) {
            return $this->error('Account is inactive', 'ACCOUNT_INACTIVE', 403);
        }

        // Limpiar rate limiter
        RateLimiter::clear($key);

        // Crear token
        $token = $user->createToken('api-token', ['*'], now()->addDays(7));

        // Registrar login
        $user->recordLogin($request->ip());

        ActivityLog::log('login', 'User logged in', $user, null, null, [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $this->success([
            'user' => $user,
            'tenant' => $tenant,
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
        ], 'Login successful');
    }

    /**
     * Logout
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        // Revocar token actual
        $request->user()->currentAccessToken()->delete();

        ActivityLog::log('logout', 'User logged out', $user);

        return $this->success(null, 'Logged out successfully');
    }

    /**
     * Obtener usuario actual
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('tenant');

        return $this->success([
            'user' => $user,
            'tenant' => $user->tenant,
        ]);
    }

    /**
     * Actualizar perfil
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'nullable|string|max:50',
            'timezone' => 'nullable|string|max:100',
            'locale' => 'nullable|string|max:10',
        ]);

        $user = $request->user();
        $user->update($request->only(['name', 'phone', 'timezone', 'locale']));

        return $this->success($user->fresh(), 'Profile updated successfully');
    }

    /**
     * Cambiar contraseña
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($request->input('current_password'), $user->password)) {
            return $this->error('Current password is incorrect', 'INVALID_PASSWORD', 400);
        }

        $user->update([
            'password' => Hash::make($request->input('new_password')),
        ]);

        // Revocar todos los tokens excepto el actual
        $currentTokenId = $user->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentTokenId)->delete();

        return $this->success(null, 'Password changed successfully');
    }

    /**
     * Solicitar reset de contraseña
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'tenant_id' => 'required|string',
        ]);

        // Siempre retornar éxito para no revelar si el email existe
        // El envío real del email se haría aquí

        return $this->success(null, 'If your email exists, you will receive a password reset link');
    }

    /**
     * Refrescar token
     */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();

        // Revocar token actual
        $request->user()->currentAccessToken()->delete();

        // Crear nuevo token
        $token = $user->createToken('api-token', ['*'], now()->addDays(7));

        return $this->success([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
        ]);
    }
}
