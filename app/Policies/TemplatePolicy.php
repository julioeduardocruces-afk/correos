<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Template;
use App\Models\User;

/**
 * TemplatePolicy
 *
 * Política de autorización para plantillas.
 */
class TemplatePolicy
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
    public function view(User $user, Template $template): bool
    {
        return $user->isActive() && $user->tenant_id === $template->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('templates.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Template $template): bool
    {
        return $user->isActive() &&
               $user->tenant_id === $template->tenant_id &&
               $user->hasPermission('templates.update');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Template $template): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $template->tenant_id) {
            return false;
        }

        // No permitir eliminar si está en uso
        if ($template->campaigns()->exists()) {
            return false;
        }

        return $user->hasPermission('templates.delete');
    }
}
