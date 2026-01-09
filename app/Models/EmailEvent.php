<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EmailEvent Model
 *
 * Registra eventos de email (apertura, click, bounce, etc.)
 */
class EmailEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'campaign_recipient_id',
        'event_type',
        'metadata',
        'link_url',
        'ip_address',
        'user_agent',
        'device_type',
        'country',
        'city',
        'bounce_type',
        'bounce_message',
        'occurred_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'occurred_at' => 'datetime',
    ];

    /* ==================== CONSTANTES ==================== */

    public const TYPE_QUEUED = 'queued';
    public const TYPE_SENT = 'sent';
    public const TYPE_DELIVERED = 'delivered';
    public const TYPE_OPENED = 'opened';
    public const TYPE_CLICKED = 'clicked';
    public const TYPE_BOUNCED = 'bounced';
    public const TYPE_COMPLAINED = 'complained';
    public const TYPE_UNSUBSCRIBED = 'unsubscribed';
    public const TYPE_FAILED = 'failed';
    public const TYPE_DEFERRED = 'deferred';

    public const BOUNCE_TYPE_HARD = 'hard';
    public const BOUNCE_TYPE_SOFT = 'soft';
    public const BOUNCE_TYPE_BLOCK = 'block';

    /* ==================== RELACIONES ==================== */

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class, 'campaign_recipient_id');
    }

    /* ==================== SCOPES ==================== */

    public function scopeByType($query, string $type)
    {
        return $query->where('event_type', $type);
    }

    public function scopeOpens($query)
    {
        return $query->where('event_type', self::TYPE_OPENED);
    }

    public function scopeClicks($query)
    {
        return $query->where('event_type', self::TYPE_CLICKED);
    }

    public function scopeBounces($query)
    {
        return $query->where('event_type', self::TYPE_BOUNCED);
    }

    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('occurred_at', '>=', now()->subHours($hours));
    }

    /* ==================== MÉTODOS ESTÁTICOS ==================== */

    /**
     * Registrar evento de apertura
     */
    public static function recordOpen(
        int $recipientId,
        string $ipAddress = null,
        string $userAgent = null
    ): self {
        return static::create([
            'campaign_recipient_id' => $recipientId,
            'event_type' => self::TYPE_OPENED,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            'device_type' => static::detectDeviceType($userAgent),
            'occurred_at' => now(),
        ]);
    }

    /**
     * Registrar evento de click
     */
    public static function recordClick(
        int $recipientId,
        string $url,
        string $ipAddress = null,
        string $userAgent = null
    ): self {
        return static::create([
            'campaign_recipient_id' => $recipientId,
            'event_type' => self::TYPE_CLICKED,
            'link_url' => $url,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            'device_type' => static::detectDeviceType($userAgent),
            'occurred_at' => now(),
        ]);
    }

    /**
     * Registrar evento de bounce
     */
    public static function recordBounce(
        int $recipientId,
        string $bounceType,
        string $message
    ): self {
        return static::create([
            'campaign_recipient_id' => $recipientId,
            'event_type' => self::TYPE_BOUNCED,
            'bounce_type' => $bounceType,
            'bounce_message' => $message,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Detectar tipo de dispositivo desde User-Agent
     */
    protected static function detectDeviceType(?string $userAgent): ?string
    {
        if (!$userAgent) {
            return null;
        }

        $userAgent = strtolower($userAgent);

        if (preg_match('/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i', $userAgent)) {
            return 'tablet';
        }

        if (preg_match('/(mobile|iphone|ipod|android|blackberry|opera mini|iemobile)/i', $userAgent)) {
            return 'mobile';
        }

        return 'desktop';
    }
}
