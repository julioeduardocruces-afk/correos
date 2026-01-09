<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ImportLog Model
 *
 * Registra el proceso de importación de archivos Excel.
 */
class ImportLog extends Model
{
    use HasFactory, HasUuid, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'user_id',
        'file_name',
        'file_path',
        'file_size',
        'file_hash',
        'type',
        'status',
        'column_mapping',
        'detected_columns',
        'unmapped_columns',
        'missing_required_columns',
        'total_rows',
        'processed_rows',
        'successful_rows',
        'failed_rows',
        'skipped_rows',
        'duplicate_rows',
        'row_errors',
        'create_missing_fields',
        'update_existing_contacts',
        'skip_duplicates',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'column_mapping' => 'array',
        'detected_columns' => 'array',
        'unmapped_columns' => 'array',
        'missing_required_columns' => 'array',
        'row_errors' => 'array',
        'file_size' => 'integer',
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'successful_rows' => 'integer',
        'failed_rows' => 'integer',
        'skipped_rows' => 'integer',
        'duplicate_rows' => 'integer',
        'create_missing_fields' => 'boolean',
        'update_existing_contacts' => 'boolean',
        'skip_duplicates' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const TYPE_CONTACTS = 'contacts';
    public const TYPE_CAMPAIGN_RECIPIENTS = 'campaign_recipients';
    public const TYPE_MIXED = 'mixed';

    public const STATUS_PENDING = 'pending';
    public const STATUS_VALIDATING = 'validating';
    public const STATUS_MAPPING = 'mapping';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    /* ==================== RELACIONES ==================== */

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_VALIDATING, self::STATUS_PROCESSING]);
    }

    public function scopeCompleted($query)
    {
        return $query->whereIn('status', [self::STATUS_COMPLETED, self::STATUS_COMPLETED_WITH_ERRORS]);
    }

    /* ==================== MÉTODOS DE ESTADO ==================== */

    /**
     * Iniciar validación
     */
    public function startValidation(): void
    {
        $this->update([
            'status' => self::STATUS_VALIDATING,
            'started_at' => now(),
        ]);
    }

    /**
     * Marcar como esperando mapeo
     */
    public function waitingForMapping(): void
    {
        $this->update(['status' => self::STATUS_MAPPING]);
    }

    /**
     * Iniciar procesamiento
     */
    public function startProcessing(): void
    {
        $this->update(['status' => self::STATUS_PROCESSING]);
    }

    /**
     * Marcar como completado
     */
    public function markAsCompleted(): void
    {
        $status = $this->failed_rows > 0
            ? self::STATUS_COMPLETED_WITH_ERRORS
            : self::STATUS_COMPLETED;

        $this->update([
            'status' => $status,
            'completed_at' => now(),
        ]);
    }

    /**
     * Marcar como fallido
     */
    public function markAsFailed(string $error = null): void
    {
        $errors = $this->row_errors ?? [];
        if ($error) {
            $errors['general'] = $error;
        }

        $this->update([
            'status' => self::STATUS_FAILED,
            'row_errors' => $errors,
            'completed_at' => now(),
        ]);
    }

    /**
     * Agregar error de fila
     */
    public function addRowError(int $rowNumber, string $error): void
    {
        $errors = $this->row_errors ?? [];
        $errors[$rowNumber] = $error;
        $this->update(['row_errors' => $errors]);
    }

    /**
     * Incrementar contador de procesados
     */
    public function incrementProcessed(bool $success = true, bool $duplicate = false): void
    {
        $this->increment('processed_rows');

        if ($duplicate) {
            $this->increment('duplicate_rows');
            $this->increment('skipped_rows');
        } elseif ($success) {
            $this->increment('successful_rows');
        } else {
            $this->increment('failed_rows');
        }
    }

    /**
     * Obtener progreso como porcentaje
     */
    public function getProgress(): float
    {
        if ($this->total_rows === 0) {
            return 0;
        }

        return round(($this->processed_rows / $this->total_rows) * 100, 2);
    }

    /**
     * Verificar si tiene columnas faltantes requeridas
     */
    public function hasMissingRequiredColumns(): bool
    {
        return !empty($this->missing_required_columns);
    }

    /**
     * Verificar si tiene columnas sin mapear
     */
    public function hasUnmappedColumns(): bool
    {
        return !empty($this->unmapped_columns);
    }
}
