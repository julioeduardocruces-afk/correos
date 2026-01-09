<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * CampaignRecipient Model
 *
 * Representa un destinatario de una campaña.
 * Almacena todas las variables de la fila/contacto para renderizado.
 */
class CampaignRecipient extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'to_email',
        'name',
        'nit',
        'cc_emails',
        'bcc_emails',
        'variables_fila',
        'rendered_subject',
        'rendered_body_html',
        'rendered_body_text',
        'status',
        'error_code',
        'error_message',
        'attempts',
        'max_attempts',
        'queued_at',
        'sent_at',
        'delivered_at',
        'opened_at',
        'clicked_at',
        'bounced_at',
        'failed_at',
        'open_count',
        'click_count',
        'clicked_links',
        'message_id',
        'provider_response',
        'excel_row_number',
    ];

    protected $casts = [
        'variables_fila' => 'array',
        'clicked_links' => 'array',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'open_count' => 'integer',
        'click_count' => 'integer',
        'excel_row_number' => 'integer',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'opened_at' => 'datetime',
        'clicked_at' => 'datetime',
        'bounced_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT = 'sent';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_INVALID_RECIPIENT = 'invalid_recipient';
    public const STATUS_RATE_LIMITED = 'rate_limited';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SKIPPED = 'skipped';

    // Códigos de error comunes
    public const ERROR_INVALID_RECIPIENT = 'INVALID_RECIPIENT';
    public const ERROR_RATE_LIMITED = 'RATE_LIMITED';
    public const ERROR_DAILY_LIMIT = 'DAILY_LIMIT_EXCEEDED';
    public const ERROR_SMTP_FAILURE = 'SMTP_FAILURE';
    public const ERROR_INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    public const ERROR_BOUNCE_HARD = 'BOUNCE_HARD';
    public const ERROR_BOUNCE_SOFT = 'BOUNCE_SOFT';
    public const ERROR_TEMPLATE_ERROR = 'TEMPLATE_ERROR';
    public const ERROR_TIMEOUT = 'TIMEOUT';

    /* ==================== RELACIONES ==================== */

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function emailQueueItem(): HasOne
    {
        return $this->hasOne(EmailQueue::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeQueued($query)
    {
        return $query->where('status', self::STATUS_QUEUED);
    }

    public function scopeSent($query)
    {
        return $query->where('status', self::STATUS_SENT);
    }

    public function scopeFailed($query)
    {
        return $query->whereIn('status', [self::STATUS_FAILED, self::STATUS_INVALID_RECIPIENT]);
    }

    public function scopeCanRetry($query)
    {
        return $query->whereIn('status', [self::STATUS_FAILED, self::STATUS_RATE_LIMITED])
            ->whereColumn('attempts', '<', 'max_attempts');
    }

    public function scopeByEmail($query, string $email)
    {
        return $query->where('to_email', strtolower(trim($email)));
    }

    /* ==================== MUTATORS ==================== */

    /**
     * Normalizar email a minúsculas
     */
    public function setToEmailAttribute($value): void
    {
        $this->attributes['to_email'] = strtolower(trim($value));
    }

    /* ==================== MÉTODOS DE VARIABLES ==================== */

    /**
     * Obtener una variable de la fila
     */
    public function getVariable(string $name, $default = null)
    {
        return data_get($this->variables_fila, strtoupper($name), $default);
    }

    /**
     * Obtener todas las variables para renderizado
     * Combina: variables de fila + datos estándar + variables globales de campaña
     */
    public function getAllVariables(): array
    {
        $variables = [
            'NOMBRE' => $this->name,
            'EMAIL' => $this->to_email,
            'NIT' => $this->nit,
        ];

        // Agregar variables de fila
        if ($this->variables_fila) {
            $variables = array_merge($variables, $this->variables_fila);
        }

        // Agregar variables globales de la campaña
        if ($this->campaign && $this->campaign->variables_globales) {
            // Las variables de fila tienen prioridad sobre las globales
            $variables = array_merge($this->campaign->variables_globales, $variables);
        }

        return $variables;
    }

    /* ==================== MÉTODOS DE ESTADO ==================== */

    /**
     * Verificar si puede reintentar
     */
    public function canRetry(): bool
    {
        return in_array($this->status, [self::STATUS_FAILED, self::STATUS_RATE_LIMITED])
            && $this->attempts < $this->max_attempts;
    }

    /**
     * Marcar como encolado
     */
    public function markAsQueued(): void
    {
        $this->update([
            'status' => self::STATUS_QUEUED,
            'queued_at' => now(),
        ]);
    }

    /**
     * Marcar como enviando
     */
    public function markAsSending(): void
    {
        $this->increment('attempts');
        $this->update([
            'status' => self::STATUS_SENDING,
        ]);
    }

    /**
     * Marcar como enviado exitosamente
     */
    public function markAsSent(string $messageId = null, string $providerResponse = null): void
    {
        $this->update([
            'status' => self::STATUS_SENT,
            'sent_at' => now(),
            'message_id' => $messageId,
            'provider_response' => $providerResponse,
            'error_code' => null,
            'error_message' => null,
        ]);

        // Actualizar estadísticas del contacto si existe
        if ($this->contact) {
            $this->contact->incrementEmailsSent();
        }

        // Actualizar estadísticas de la campaña
        $this->campaign->increment('sent_count');
    }

    /**
     * Marcar como fallido
     */
    public function markAsFailed(string $errorCode, string $errorMessage): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'failed_at' => now(),
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
        ]);

        $this->campaign->increment('failed_count');
    }

    /**
     * Marcar como rebotado
     */
    public function markAsBounced(string $bounceType, string $message): void
    {
        $errorCode = $bounceType === 'hard' ? self::ERROR_BOUNCE_HARD : self::ERROR_BOUNCE_SOFT;

        $this->update([
            'status' => self::STATUS_BOUNCED,
            'bounced_at' => now(),
            'error_code' => $errorCode,
            'error_message' => $message,
        ]);

        // Marcar contacto como rebotado si es hard bounce
        if ($bounceType === 'hard' && $this->contact) {
            $this->contact->markAsBounced();
        }

        $this->campaign->increment('bounced_count');
    }

    /**
     * Marcar como destinatario inválido
     */
    public function markAsInvalidRecipient(string $message): void
    {
        $this->update([
            'status' => self::STATUS_INVALID_RECIPIENT,
            'failed_at' => now(),
            'error_code' => self::ERROR_INVALID_RECIPIENT,
            'error_message' => $message,
        ]);

        // Marcar contacto como inválido
        if ($this->contact) {
            $this->contact->update(['status' => Contact::STATUS_INVALID]);
        }

        $this->campaign->increment('failed_count');
    }

    /**
     * Marcar como rate limited (para reintento)
     */
    public function markAsRateLimited(): void
    {
        $this->update([
            'status' => self::STATUS_RATE_LIMITED,
            'error_code' => self::ERROR_RATE_LIMITED,
            'error_message' => 'Rate limit exceeded, will retry',
        ]);
    }

    /**
     * Registrar apertura
     */
    public function recordOpen(string $ipAddress = null, string $userAgent = null): void
    {
        if ($this->opened_at === null) {
            $this->update(['opened_at' => now()]);
            $this->campaign->increment('opened_count');

            if ($this->contact) {
                $this->contact->incrementEmailsOpened();
            }
        }

        $this->increment('open_count');

        // Registrar evento
        $this->events()->create([
            'event_type' => 'opened',
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Registrar click
     */
    public function recordClick(string $url, string $ipAddress = null, string $userAgent = null): void
    {
        if ($this->clicked_at === null) {
            $this->update(['clicked_at' => now()]);
            $this->campaign->increment('clicked_count');

            if ($this->contact) {
                $this->contact->incrementEmailsClicked();
            }
        }

        $this->increment('click_count');

        // Agregar URL a la lista de clicks
        $clickedLinks = $this->clicked_links ?? [];
        if (!in_array($url, $clickedLinks)) {
            $clickedLinks[] = $url;
            $this->update(['clicked_links' => $clickedLinks]);
        }

        // Registrar evento
        $this->events()->create([
            'event_type' => 'clicked',
            'link_url' => $url,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Renderizar el contenido usando la plantilla de la campaña
     */
    public function renderContent(): void
    {
        $template = $this->campaign->template;
        if (!$template) {
            return;
        }

        $variables = $this->getAllVariables();

        $this->update([
            'rendered_subject' => $template->renderSubject($variables),
            'rendered_body_html' => $template->renderBodyHtml($variables),
            'rendered_body_text' => $template->renderBodyText($variables),
        ]);
    }
}
