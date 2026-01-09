<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ActivityLog Model
 *
 * Registra acciones y eventos del sistema para auditoría.
 */
class ActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'action',
        'model_type',
        'model_id',
        'description',
        'old_values',
        'new_values',
        'metadata',
        'ip_address',
        'user_agent',
        'request_url',
        'request_method',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    /* ==================== CONSTANTES ==================== */

    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_DELETED = 'deleted';
    public const ACTION_RESTORED = 'restored';
    public const ACTION_LOGIN = 'login';
    public const ACTION_LOGOUT = 'logout';
    public const ACTION_SENT = 'sent';
    public const ACTION_FAILED = 'failed';
    public const ACTION_IMPORTED = 'imported';
    public const ACTION_EXPORTED = 'exported';

    /* ==================== RELACIONES ==================== */

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    public function scopeForModel($query, string $modelType, int $modelId = null)
    {
        $query->where('model_type', $modelType);

        if ($modelId) {
            $query->where('model_id', $modelId);
        }

        return $query;
    }

    public function scopeByUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    /* ==================== MÉTODOS ESTÁTICOS ==================== */

    /**
     * Registrar una actividad
     */
    public static function log(
        string $action,
        string $description = null,
        Model $model = null,
        array $oldValues = null,
        array $newValues = null,
        array $metadata = null
    ): self {
        $tenantId = app('current_tenant_id');
        $user = auth()->user();
        $request = request();

        return static::create([
            'tenant_id' => $tenantId,
            'user_id' => $user?->id,
            'action' => $action,
            'model_type' => $model ? get_class($model) : null,
            'model_id' => $model?->id,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => substr($request->userAgent() ?? '', 0, 500),
            'request_url' => substr($request->fullUrl() ?? '', 0, 500),
            'request_method' => $request->method(),
            'created_at' => now(),
        ]);
    }

    /**
     * Registrar creación de modelo
     */
    public static function logCreated(Model $model, string $description = null): self
    {
        return static::log(
            self::ACTION_CREATED,
            $description ?? class_basename($model) . ' creado',
            $model,
            null,
            $model->toArray()
        );
    }

    /**
     * Registrar actualización de modelo
     */
    public static function logUpdated(Model $model, array $oldValues, string $description = null): self
    {
        return static::log(
            self::ACTION_UPDATED,
            $description ?? class_basename($model) . ' actualizado',
            $model,
            $oldValues,
            $model->toArray()
        );
    }

    /**
     * Registrar eliminación de modelo
     */
    public static function logDeleted(Model $model, string $description = null): self
    {
        return static::log(
            self::ACTION_DELETED,
            $description ?? class_basename($model) . ' eliminado',
            $model,
            $model->toArray()
        );
    }
}
