<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Sender;
use App\Models\User;

/**
 * SenderPolicy
 *
 * Política de autorización para remitentes.
 */
class SenderPolicy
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
    public function view(User $user, Sender $sender): bool
    {
        return $user->isActive() && $user->tenant_id === $sender->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isActive() && $user->isManager();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Sender $sender): bool
    {
        return $user->isActive() &&
               $user->tenant_id === $sender->tenant_id &&
               $user->isManager();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Sender $sender): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $sender->tenant_id) {
            return false;
        }

        // Solo admins pueden eliminar senders
        return $user->isAdmin();
    }
}
