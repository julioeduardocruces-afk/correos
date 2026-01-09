<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

/**
 * CampaignPolicy
 *
 * Política de autorización para campañas.
 */
class CampaignPolicy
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
    public function view(User $user, Campaign $campaign): bool
    {
        return $user->isActive() && $user->tenant_id === $campaign->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('campaigns.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Campaign $campaign): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $campaign->tenant_id) {
            return false;
        }

        return $user->hasPermission('campaigns.update') && $campaign->canBeEdited();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Campaign $campaign): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $campaign->tenant_id) {
            return false;
        }

        return $user->hasPermission('campaigns.delete') && !$campaign->isInProgress();
    }

    /**
     * Determine whether the user can send the campaign.
     */
    public function send(User $user, Campaign $campaign): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $campaign->tenant_id) {
            return false;
        }

        return $user->hasPermission('campaigns.send') && $campaign->canBeSent();
    }

    /**
     * Determine whether the user can pause the campaign.
     */
    public function pause(User $user, Campaign $campaign): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $campaign->tenant_id) {
            return false;
        }

        return $user->hasPermission('campaigns.send') && $campaign->canBePaused();
    }

    /**
     * Determine whether the user can cancel the campaign.
     */
    public function cancel(User $user, Campaign $campaign): bool
    {
        if (!$user->isActive() || $user->tenant_id !== $campaign->tenant_id) {
            return false;
        }

        return $user->hasPermission('campaigns.delete') && $campaign->canBeCancelled();
    }
}
