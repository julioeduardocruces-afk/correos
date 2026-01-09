<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EmailQueue Model
 *
 * Representa un item en la cola de envío de correos.
 * Procesado por el cron worker.
 */
class EmailQueue extends Model
{
    use HasFactory, HasUuid;

    protected $table = 'email_queue';

    protected $fillable = [
        'campaign_recipient_id',
        'sender_id',
        'priority',
        'scheduled_at',
        'available_at',
        'status',
        'attempts',
        'max_attempts',
        'last_attempt_at',
        'next_attempt_at',
        'reserved_by',
        'reserved_at',
        'result_message',
        'completed_at',
    ];

    protected $casts = [
        'priority' => 'integer',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'scheduled_at' => 'datetime',
        'available_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'next_attempt_at' => 'datetime',
        'reserved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const STATUS_PENDING = 'pending';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public const PRIORITY_HIGH = 1;
    public const PRIORITY_NORMAL = 5;
    public const PRIORITY_LOW = 10;

    /* ==================== RELACIONES ==================== */

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class, 'campaign_recipient_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Sender::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', self::STATUS_PENDING)
            ->where('available_at', '<=', now());
    }

    public function scopeByPriority($query)
    {
        return $query->orderBy('priority', 'asc')
            ->orderBy('scheduled_at', 'asc');
    }

    public function scopeForSender($query, int $senderId)
    {
        return $query->where('sender_id', $senderId);
    }

    public function scopeCanProcess($query)
    {
        return $query->where('status', self::STATUS_PENDING)
            ->where('available_at', '<=', now())
            ->whereColumn('attempts', '<', 'max_attempts');
    }

    public function scopeStale($query, int $minutes = 30)
    {
        return $query->where('status', self::STATUS_RESERVED)
            ->where('reserved_at', '<', now()->subMinutes($minutes));
    }

    /* ==================== MÉTODOS DE RESERVA ==================== */

    /**
     * Reservar el item para procesamiento
     */
    public function reserve(string $workerId): bool
    {
        // Usar actualización atómica para evitar race conditions
        $affected = static::where('id', $this->id)
            ->where('status', self::STATUS_PENDING)
            ->update([
                'status' => self::STATUS_RESERVED,
                'reserved_by' => $workerId,
                'reserved_at' => now(),
            ]);

        if ($affected) {
            $this->refresh();
            return true;
        }

        return false;
    }

    /**
     * Liberar reserva (rollback)
     */
    public function release(): void
    {
        $this->update([
            'status' => self::STATUS_PENDING,
            'reserved_by' => null,
            'reserved_at' => null,
        ]);
    }

    /**
     * Marcar como procesando
     */
    public function markAsProcessing(): void
    {
        $this->increment('attempts');
        $this->update([
            'status' => self::STATUS_PROCESSING,
            'last_attempt_at' => now(),
        ]);
    }

    /**
     * Marcar como completado
     */
    public function markAsDone(string $message = null): void
    {
        $this->update([
            'status' => self::STATUS_DONE,
            'completed_at' => now(),
            'result_message' => $message,
            'reserved_by' => null,
        ]);
    }

    /**
     * Marcar como fallido
     */
    public function markAsFailed(string $message): void
    {
        $newStatus = $this->attempts >= $this->max_attempts
            ? self::STATUS_FAILED
            : self::STATUS_PENDING;

        $nextAttempt = null;
        if ($newStatus === self::STATUS_PENDING) {
            // Backoff exponencial: 1min, 5min, 30min
            $delays = [1, 5, 30];
            $delayMinutes = $delays[min($this->attempts - 1, count($delays) - 1)];
            $nextAttempt = now()->addMinutes($delayMinutes);
        }

        $this->update([
            'status' => $newStatus,
            'result_message' => $message,
            'reserved_by' => null,
            'reserved_at' => null,
            'next_attempt_at' => $nextAttempt,
            'available_at' => $nextAttempt ?? $this->available_at,
        ]);
    }

    /**
     * Cancelar el item
     */
    public function cancel(): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'completed_at' => now(),
        ]);
    }

    /* ==================== MÉTODOS ESTÁTICOS ==================== */

    /**
     * Liberar items reservados que se quedaron colgados
     */
    public static function releaseStaleReservations(int $minutes = 30): int
    {
        return static::stale($minutes)->update([
            'status' => self::STATUS_PENDING,
            'reserved_by' => null,
            'reserved_at' => null,
        ]);
    }

    /**
     * Obtener el siguiente item disponible para un sender
     */
    public static function getNextForSender(int $senderId, string $workerId): ?self
    {
        $item = static::canProcess()
            ->forSender($senderId)
            ->byPriority()
            ->first();

        if ($item && $item->reserve($workerId)) {
            return $item;
        }

        return null;
    }

    /**
     * Obtener siguiente item disponible de cualquier sender
     */
    public static function getNext(string $workerId): ?self
    {
        $item = static::canProcess()
            ->byPriority()
            ->first();

        if ($item && $item->reserve($workerId)) {
            return $item;
        }

        return null;
    }

    /**
     * Crear item de cola para un recipient
     */
    public static function createForRecipient(
        CampaignRecipient $recipient,
        int $senderId,
        int $priority = self::PRIORITY_NORMAL,
        ?\DateTime $scheduledAt = null
    ): self {
        return static::create([
            'campaign_recipient_id' => $recipient->id,
            'sender_id' => $senderId,
            'priority' => $priority,
            'scheduled_at' => $scheduledAt ?? now(),
            'available_at' => $scheduledAt ?? now(),
            'status' => self::STATUS_PENDING,
            'max_attempts' => 3,
        ]);
    }
}
