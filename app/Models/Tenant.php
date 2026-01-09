<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tenant Model
 *
 * Representa una organización/empresa en el sistema multi-tenant.
 * Cada tenant tiene sus propios usuarios, contactos, campañas, etc.
 */
class Tenant extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'email',
        'phone',
        'address',
        'logo_path',
        'status',
        'settings',
        'max_users',
        'max_contacts',
        'max_campaigns_per_month',
        'trial_ends_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'trial_ends_at' => 'datetime',
        'max_users' => 'integer',
        'max_contacts' => 'integer',
        'max_campaigns_per_month' => 'integer',
    ];

    protected $hidden = [
        'id', // Ocultar ID interno, usar UUID en APIs
    ];

    /* ==================== RELACIONES ==================== */

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function senders(): HasMany
    {
        return $this->hasMany(Sender::class);
    }

    public function customFieldsDefinitions(): HasMany
    {
        return $this->hasMany(CustomFieldDefinition::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function lists(): HasMany
    {
        return $this->hasMany(ContactList::class);
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function importLogs(): HasMany
    {
        return $this->hasMany(ImportLog::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeBySlug($query, string $slug)
    {
        return $query->where('slug', $slug);
    }

    public function scopeByDomain($query, string $domain)
    {
        return $query->where('domain', $domain);
    }

    /* ==================== ACCESSORS & MUTATORS ==================== */

    /**
     * Obtener configuración específica
     */
    public function getSetting(string $key, $default = null)
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * Establecer configuración específica
     */
    public function setSetting(string $key, $value): void
    {
        $settings = $this->settings ?? [];
        data_set($settings, $key, $value);
        $this->settings = $settings;
    }

    /* ==================== MÉTODOS DE NEGOCIO ==================== */

    /**
     * Verificar si el tenant está activo
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Verificar si el tenant está en período de prueba
     */
    public function isOnTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    /**
     * Verificar si el período de prueba ha expirado
     */
    public function trialHasExpired(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isPast();
    }

    /**
     * Verificar si puede agregar más usuarios
     */
    public function canAddUser(): bool
    {
        return $this->users()->count() < $this->max_users;
    }

    /**
     * Verificar si puede agregar más contactos
     */
    public function canAddContact(): bool
    {
        return $this->contacts()->count() < $this->max_contacts;
    }

    /**
     * Obtener el número de campañas enviadas este mes
     */
    public function campaignsSentThisMonth(): int
    {
        return $this->campaigns()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();
    }

    /**
     * Verificar si puede crear más campañas este mes
     */
    public function canCreateCampaign(): bool
    {
        return $this->campaignsSentThisMonth() < $this->max_campaigns_per_month;
    }
}
