<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Campaign Model
 *
 * Representa una campaña de correo masivo.
 * Puede ser de tipo Excel (cargando archivo) o internal_contacts (usando listas).
 */
class Campaign extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'template_id',
        'sender_id',
        'created_by',
        'name',
        'description',
        'type',
        'variables_globales',
        'file_original_name',
        'file_path',
        'file_size',
        'file_hash',
        'scheduled_at',
        'started_at',
        'finished_at',
        'paused_at',
        'cancelled_at',
        'status',
        'total_recipients',
        'sent_count',
        'failed_count',
        'bounced_count',
        'opened_count',
        'clicked_count',
        'unsubscribed_count',
        'track_opens',
        'track_clicks',
        'save_contacts_from_excel',
        'list_ids',
        'last_error',
        'processing_log',
    ];

    protected $casts = [
        'variables_globales' => 'array',
        'list_ids' => 'array',
        'processing_log' => 'array',
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'paused_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'file_size' => 'integer',
        'total_recipients' => 'integer',
        'sent_count' => 'integer',
        'failed_count' => 'integer',
        'bounced_count' => 'integer',
        'opened_count' => 'integer',
        'clicked_count' => 'integer',
        'unsubscribed_count' => 'integer',
        'track_opens' => 'boolean',
        'track_clicks' => 'boolean',
        'save_contacts_from_excel' => 'boolean',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const TYPE_EXCEL = 'excel';
    public const TYPE_INTERNAL = 'internal_contacts';
    public const TYPE_MIXED = 'mixed';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_VALIDATING = 'validating';
    public const STATUS_READY = 'ready';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_SENDING = 'sending';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_FAILED = 'failed';

    /* ==================== RELACIONES ==================== */

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Sender::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /**
     * Obtener items de cola de email a través de recipients
     */
    public function emailQueueItems()
    {
        return $this->hasManyThrough(
            EmailQueue::class,
            CampaignRecipient::class,
            'campaign_id', // FK en campaign_recipients
            'campaign_recipient_id', // FK en email_queue
            'id', // Local key en campaigns
            'id' // Local key en campaign_recipients
        );
    }

    public function importLogs(): HasMany
    {
        return $this->hasMany(ImportLog::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED);
    }

    public function scopeSending($query)
    {
        return $query->where('status', self::STATUS_SENDING);
    }

    public function scopeFinished($query)
    {
        return $query->where('status', self::STATUS_FINISHED);
    }

    public function scopeReadyToSend($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED)
            ->where('scheduled_at', '<=', now());
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeSearch($query, string $search)
    {
        $search = '%' . $search . '%';
        return $query->where('name', 'like', $search);
    }

    /* ==================== MÉTODOS DE ESTADO ==================== */

    /**
     * Verificar si la campaña puede ser editada
     */
    public function canBeEdited(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_READY]);
    }

    /**
     * Verificar si la campaña puede ser enviada
     */
    public function canBeSent(): bool
    {
        return in_array($this->status, [self::STATUS_READY, self::STATUS_SCHEDULED])
            && $this->template_id !== null
            && $this->sender_id !== null
            && $this->total_recipients > 0;
    }

    /**
     * Verificar si la campaña puede ser pausada
     */
    public function canBePaused(): bool
    {
        return $this->status === self::STATUS_SENDING;
    }

    /**
     * Verificar si la campaña puede ser reanudada
     */
    public function canBeResumed(): bool
    {
        return $this->status === self::STATUS_PAUSED;
    }

    /**
     * Verificar si la campaña puede ser cancelada
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, [
            self::STATUS_SCHEDULED,
            self::STATUS_SENDING,
            self::STATUS_PAUSED,
        ]);
    }

    /**
     * Verificar si está en progreso
     */
    public function isInProgress(): bool
    {
        return in_array($this->status, [self::STATUS_SENDING, self::STATUS_PAUSED]);
    }

    /**
     * Verificar si está terminada
     */
    public function isCompleted(): bool
    {
        return in_array($this->status, [
            self::STATUS_FINISHED,
            self::STATUS_CANCELLED,
            self::STATUS_FAILED,
        ]);
    }

    /* ==================== MÉTODOS DE TRANSICIÓN DE ESTADO ==================== */

    /**
     * Marcar como lista para enviar
     */
    public function markAsReady(): void
    {
        $this->update([
            'status' => self::STATUS_READY,
        ]);
    }

    /**
     * Programar el envío
     */
    public function schedule(\DateTime $scheduledAt): void
    {
        $this->update([
            'status' => self::STATUS_SCHEDULED,
            'scheduled_at' => $scheduledAt,
        ]);
    }

    /**
     * Iniciar el envío
     */
    public function startSending(): void
    {
        $this->update([
            'status' => self::STATUS_SENDING,
            'started_at' => now(),
        ]);
    }

    /**
     * Pausar el envío
     */
    public function pause(): void
    {
        $this->update([
            'status' => self::STATUS_PAUSED,
            'paused_at' => now(),
        ]);
    }

    /**
     * Reanudar el envío
     */
    public function resume(): void
    {
        $this->update([
            'status' => self::STATUS_SENDING,
            'paused_at' => null,
        ]);
    }

    /**
     * Cancelar la campaña
     */
    public function cancel(): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);

        // Cancelar items pendientes en cola
        $this->recipients()
            ->whereIn('status', ['pending', 'queued'])
            ->update(['status' => 'cancelled']);
    }

    /**
     * Marcar como finalizada
     */
    public function markAsFinished(): void
    {
        $this->update([
            'status' => self::STATUS_FINISHED,
            'finished_at' => now(),
        ]);
    }

    /**
     * Marcar como fallida
     */
    public function markAsFailed(string $error): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'last_error' => $error,
        ]);
    }

    /* ==================== MÉTODOS DE ESTADÍSTICAS ==================== */

    /**
     * Refrescar estadísticas desde los recipients
     */
    public function refreshStats(): void
    {
        $stats = $this->recipients()
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = "sent" THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = "bounced" THEN 1 ELSE 0 END) as bounced,
                SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as opened,
                SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicked
            ')
            ->first();

        $this->update([
            'total_recipients' => $stats->total ?? 0,
            'sent_count' => $stats->sent ?? 0,
            'failed_count' => $stats->failed ?? 0,
            'bounced_count' => $stats->bounced ?? 0,
            'opened_count' => $stats->opened ?? 0,
            'clicked_count' => $stats->clicked ?? 0,
        ]);

        // Verificar si la campaña ha terminado
        $pendingCount = $this->recipients()
            ->whereIn('status', ['pending', 'queued', 'sending'])
            ->count();

        if ($pendingCount === 0 && $this->status === self::STATUS_SENDING) {
            $this->markAsFinished();
        }
    }

    /**
     * Obtener porcentaje de progreso
     */
    public function getProgressPercentage(): float
    {
        if ($this->total_recipients === 0) {
            return 0;
        }

        $processed = $this->sent_count + $this->failed_count + $this->bounced_count;
        return round(($processed / $this->total_recipients) * 100, 2);
    }

    /**
     * Agregar entrada al log de procesamiento
     */
    public function addToProcessingLog(string $message, string $level = 'info'): void
    {
        $log = $this->processing_log ?? [];
        $log[] = [
            'timestamp' => now()->toIso8601String(),
            'level' => $level,
            'message' => $message,
        ];

        $this->update(['processing_log' => $log]);
    }

    /**
     * Obtener una variable global
     */
    public function getGlobalVariable(string $key, $default = null)
    {
        return data_get($this->variables_globales, $key, $default);
    }
}
