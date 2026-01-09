<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ContactList Model (tabla: lists)
 *
 * Representa una lista de contactos para organización.
 * Puede ser estática (contactos agregados manualmente) o dinámica (basada en filtros).
 */
class ContactList extends Model
{
    use HasFactory, HasUuid, BelongsToTenant, SoftDeletes;

    protected $table = 'lists';

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'type',
        'filters',
        'contacts_count',
        'active_contacts_count',
        'is_active',
        'color',
    ];

    protected $casts = [
        'filters' => 'array',
        'contacts_count' => 'integer',
        'active_contacts_count' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'id',
    ];

    /* ==================== CONSTANTES ==================== */

    public const TYPE_STATIC = 'static';
    public const TYPE_DYNAMIC = 'dynamic';

    /* ==================== RELACIONES ==================== */

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'list_contacts', 'list_id', 'contact_id')
            ->withPivot('added_at', 'added_by');
    }

    public function activeContacts(): BelongsToMany
    {
        return $this->contacts()->where('status', Contact::STATUS_ACTIVE);
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeStatic($query)
    {
        return $query->where('type', self::TYPE_STATIC);
    }

    public function scopeDynamic($query)
    {
        return $query->where('type', self::TYPE_DYNAMIC);
    }

    /* ==================== MÉTODOS DE CONTACTOS ==================== */

    /**
     * Agregar un contacto a la lista
     */
    public function addContact(Contact $contact, ?string $addedBy = null): bool
    {
        if ($this->contacts()->where('contact_id', $contact->id)->exists()) {
            return false; // Ya existe en la lista
        }

        $this->contacts()->attach($contact->id, [
            'added_at' => now(),
            'added_by' => $addedBy,
        ]);

        $this->refreshCounts();
        return true;
    }

    /**
     * Remover un contacto de la lista
     */
    public function removeContact(Contact $contact): bool
    {
        $detached = $this->contacts()->detach($contact->id);
        if ($detached) {
            $this->refreshCounts();
        }
        return $detached > 0;
    }

    /**
     * Agregar múltiples contactos
     */
    public function addContacts(array $contactIds, ?string $addedBy = null): int
    {
        $existingIds = $this->contacts()->pluck('contacts.id')->toArray();
        $newIds = array_diff($contactIds, $existingIds);

        if (empty($newIds)) {
            return 0;
        }

        $attachData = [];
        foreach ($newIds as $id) {
            $attachData[$id] = [
                'added_at' => now(),
                'added_by' => $addedBy,
            ];
        }

        $this->contacts()->attach($attachData);
        $this->refreshCounts();

        return count($newIds);
    }

    /**
     * Refrescar los contadores de la lista
     */
    public function refreshCounts(): void
    {
        $this->update([
            'contacts_count' => $this->contacts()->count(),
            'active_contacts_count' => $this->activeContacts()->count(),
        ]);
    }

    /**
     * Obtener contactos para una lista dinámica (basada en filtros)
     */
    public function getDynamicContacts()
    {
        if ($this->type !== self::TYPE_DYNAMIC || empty($this->filters)) {
            return collect();
        }

        $query = Contact::query();

        foreach ($this->filters as $filter) {
            $field = $filter['field'] ?? null;
            $operator = $filter['operator'] ?? '=';
            $value = $filter['value'] ?? null;

            if (!$field) {
                continue;
            }

            // Campos estándar
            if (in_array($field, ['name', 'email', 'nit', 'status', 'source'])) {
                $query->where($field, $operator, $value);
            }
            // Campos personalizados (JSON)
            else {
                $query->whereJsonContains('custom_fields->' . $field, $value);
            }
        }

        return $query->get();
    }

    /**
     * Obtener todos los contactos (estáticos o dinámicos)
     */
    public function getAllContacts()
    {
        if ($this->type === self::TYPE_DYNAMIC) {
            return $this->getDynamicContacts();
        }

        return $this->contacts;
    }

    /**
     * Verificar si un contacto está en la lista
     */
    public function hasContact(Contact $contact): bool
    {
        return $this->contacts()->where('contact_id', $contact->id)->exists();
    }
}
