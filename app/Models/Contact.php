<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Contact Model
 *
 * Representa un contacto interno del tenant.
 * Almacena variables personalizadas en formato JSON.
 */
class Contact extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'nit',
        'custom_fields',
        'status',
        'emails_sent',
        'emails_opened',
        'emails_clicked',
        'emails_bounced',
        'last_email_sent_at',
        'last_email_opened_at',
        'source',
        'source_detail',
        'subscribed_at',
        'unsubscribed_at',
        'unsubscribe_reason',
    ];

    protected $casts = [
        'custom_fields' => 'array',
        'emails_sent' => 'integer',
        'emails_opened' => 'integer',
        'emails_clicked' => 'integer',
        'emails_bounced' => 'integer',
        'last_email_sent_at' => 'datetime',
        'last_email_opened_at' => 'datetime',
        'subscribed_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const STATUS_ACTIVE = 'active';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_COMPLAINED = 'complained';
    public const STATUS_INVALID = 'invalid';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_IMPORT = 'import';
    public const SOURCE_API = 'api';
    public const SOURCE_FORM = 'form';

    /* ==================== RELACIONES ==================== */

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ContactList::class, 'list_contacts', 'contact_id', 'list_id')
            ->withPivot('added_at', 'added_by')
            ->withTimestamps();
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeSubscribed($query)
    {
        return $query->whereNotIn('status', [self::STATUS_UNSUBSCRIBED, self::STATUS_COMPLAINED]);
    }

    public function scopeByEmail($query, string $email)
    {
        return $query->where('email', strtolower(trim($email)));
    }

    public function scopeInList($query, int $listId)
    {
        return $query->whereHas('lists', function ($q) use ($listId) {
            $q->where('lists.id', $listId);
        });
    }

    public function scopeSearch($query, string $search)
    {
        $search = '%' . $search . '%';
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', $search)
              ->orWhere('email', 'like', $search)
              ->orWhere('nit', 'like', $search);
        });
    }

    /* ==================== MUTATORS ==================== */

    /**
     * Normalizar email a minúsculas
     */
    public function setEmailAttribute($value): void
    {
        $this->attributes['email'] = strtolower(trim($value));
    }

    /* ==================== MÉTODOS DE CUSTOM FIELDS ==================== */

    /**
     * Obtener el valor de una variable personalizada
     */
    public function getCustomField(string $name, $default = null)
    {
        $name = strtoupper($name);
        return data_get($this->custom_fields, $name, $default);
    }

    /**
     * Establecer el valor de una variable personalizada
     */
    public function setCustomField(string $name, $value): void
    {
        $name = strtoupper($name);
        $customFields = $this->custom_fields ?? [];
        $customFields[$name] = $value;
        $this->custom_fields = $customFields;
    }

    /**
     * Obtener todas las variables para renderizado de plantillas
     * Combina campos estándar y personalizados
     */
    public function getAllVariables(): array
    {
        return array_merge(
            [
                'NOMBRE' => $this->name,
                'EMAIL' => $this->email,
                'NIT' => $this->nit,
            ],
            $this->custom_fields ?? []
        );
    }

    /**
     * Validar los custom_fields contra las definiciones del tenant
     */
    public function validateCustomFields(): array
    {
        $errors = [];
        $definitions = CustomFieldDefinition::active()->get();

        foreach ($definitions as $definition) {
            $value = $this->getCustomField($definition->name);
            $validation = $definition->validateValue($value);

            if (!$validation['valid']) {
                $errors[$definition->name] = $validation['message'];
            }
        }

        return $errors;
    }

    /* ==================== MÉTODOS DE ESTADO ==================== */

    /**
     * Verificar si el contacto puede recibir correos
     */
    public function canReceiveEmails(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Marcar como rebotado
     */
    public function markAsBounced(): void
    {
        $this->update([
            'status' => self::STATUS_BOUNCED,
            'emails_bounced' => $this->emails_bounced + 1,
        ]);
    }

    /**
     * Marcar como desuscrito
     */
    public function unsubscribe(?string $reason = null): void
    {
        $this->update([
            'status' => self::STATUS_UNSUBSCRIBED,
            'unsubscribed_at' => now(),
            'unsubscribe_reason' => $reason,
        ]);
    }

    /**
     * Incrementar estadísticas de envío
     */
    public function incrementEmailsSent(): void
    {
        $this->increment('emails_sent');
        $this->update(['last_email_sent_at' => now()]);
    }

    /**
     * Incrementar estadísticas de apertura
     */
    public function incrementEmailsOpened(): void
    {
        $this->increment('emails_opened');
        $this->update(['last_email_opened_at' => now()]);
    }

    /**
     * Incrementar estadísticas de clicks
     */
    public function incrementEmailsClicked(): void
    {
        $this->increment('emails_clicked');
    }
}
