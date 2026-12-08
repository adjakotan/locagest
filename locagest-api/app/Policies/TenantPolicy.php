<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function view(User $user, Tenant $tenant): bool
    {
        return Tenant::visibleTo($user)->whereKey($tenant->id)->exists();
    }

    /** Modifier la fiche, inviter : propriétaire, ou gestionnaire « baux » de ce propriétaire. */
    public function update(User $user, Tenant $tenant): bool
    {
        return $user->isOwner()
            ? $tenant->owner_id === $user->id
            : in_array($tenant->owner_id, $user->ownerIds('can_manage_leases'), true);
    }
}
