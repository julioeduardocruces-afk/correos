<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\Encryptable;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

/**
 * Sender Model
 *
 * Representa un remitente de correo configurado para un tenant.
 * Incluye configuración SMTP u OAuth2 encriptada.
 */
class Sender extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes, Encryptable;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'reply_to',
        'auth_type',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password',
        'smtp_encryption',
        'oauth_provider',
        'oauth_client_id',
        'oauth_client_secret',
        'oauth_access_token',
        'oauth_refresh_token',
        'oauth_token_expires_at',
        'daily_limit',
        'rate_limit_per_minute',
        'sent_today',
        'last_reset_sent_today_at',
        'status',
        'is_verified',
        'last_verified_at',
        'last_error',
    ];

    /**
     * Atributos que deben ser encriptados en la base de datos
     */
    protected $encryptable = [
        'smtp_password',
        'oauth_client_secret',
        'oauth_access_token',
        'oauth_refresh_token',
    ];

    protected $casts = [
        'oauth_token_expires_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'last_reset_sent_today_at' => 'datetime',
        'daily_limit' => 'integer',
        'rate_limit_per_minute' => 'integer',
        'sent_today' => 'integer',
        'is_verified' => 'boolean',
    ];

    protected $hidden = [
        'id',
        'smtp_password',
        'oauth_client_secret',
        'oauth_access_token',
        'oauth_refresh_token',
    ];

    /* ==================== RELACIONES ==================== */

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function emailQueue(): HasMany
    {
        return $this->hasMany(EmailQueue::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeSmtp($query)
    {
        return $query->where('auth_type', 'smtp');
    }

    public function scopeOauth($query)
    {
        return $query->where('auth_type', 'oauth2');
    }

    /* ==================== MÉTODOS DE LÍMITES ==================== */

    /**
     * Verificar y resetear el contador diario si es necesario
     */
    public function checkAndResetDailyCounter(): void
    {
        $lastReset = $this->last_reset_sent_today_at;

        // Si nunca se ha reseteado o el último reset fue ayer o antes
        if (!$lastReset || !$lastReset->isToday()) {
            $this->update([
                'sent_today' => 0,
                'last_reset_sent_today_at' => now(),
            ]);
        }
    }

    /**
     * Verificar si puede enviar más correos hoy
     */
    public function canSendToday(): bool
    {
        $this->checkAndResetDailyCounter();
        return $this->sent_today < $this->daily_limit;
    }

    /**
     * Obtener correos restantes hoy
     */
    public function remainingToday(): int
    {
        $this->checkAndResetDailyCounter();
        return max(0, $this->daily_limit - $this->sent_today);
    }

    /**
     * Verificar si puede enviar respetando el rate limit por minuto
     * Esto requiere verificar los envíos del último minuto
     */
    public function canSendNow(): bool
    {
        if (!$this->canSendToday()) {
            return false;
        }

        // Contar envíos en el último minuto
        $sentLastMinute = CampaignRecipient::whereHas('campaign', function ($q) {
            $q->where('sender_id', $this->id);
        })
            ->where('sent_at', '>=', now()->subMinute())
            ->count();

        return $sentLastMinute < $this->rate_limit_per_minute;
    }

    /**
     * Incrementar el contador de envíos
     */
    public function incrementSentToday(int $count = 1): void
    {
        $this->increment('sent_today', $count);
    }

    /* ==================== MÉTODOS DE ESTADO ==================== */

    /**
     * Verificar si el sender está activo y puede usarse
     */
    public function isUsable(): bool
    {
        return $this->status === 'active' && $this->is_verified;
    }

    /**
     * Verificar si el token OAuth ha expirado
     */
    public function oauthTokenExpired(): bool
    {
        if ($this->auth_type !== 'oauth2') {
            return false;
        }

        return $this->oauth_token_expires_at !== null &&
               $this->oauth_token_expires_at->isPast();
    }

    /**
     * Marcar como fallido con error
     */
    public function markAsFailed(string $error): void
    {
        $this->update([
            'status' => 'failed',
            'last_error' => $error,
        ]);
    }

    /**
     * Obtener la configuración SMTP para el mailer
     */
    public function getSmtpConfig(): array
    {
        return [
            'transport' => 'smtp',
            'host' => $this->smtp_host,
            'port' => (int) $this->smtp_port,
            'encryption' => $this->smtp_encryption,
            'username' => $this->smtp_username,
            'password' => $this->smtp_password,
            'timeout' => null,
        ];
    }
}
