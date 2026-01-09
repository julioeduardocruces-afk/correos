<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

/**
 * ContactPolicy
 *
 * Política de autorización para contactos.
 */
class ContactPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Contact $contact): bool
    {
        return $user->isActive() && $user->tenant_id === $contact->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('contacts.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Contact $contact): bool
    {
        return $user->isActive() &&
               $user->tenant_id === $contact->tenant_id &&
               $user->hasPermission('contacts.update');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Contact $contact): bool
    {
        return $user->isActive() &&
               $user->tenant_id === $contact->tenant_id &&
               $user->hasPermission('contacts.delete');
    }

    /**
     * Determine whether the user can bulk import contacts.
     */
    public function import(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('contacts.import');
    }

    /**
     * Determine whether the user can export contacts.
     */
    public function export(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('contacts.export');
    }
}
