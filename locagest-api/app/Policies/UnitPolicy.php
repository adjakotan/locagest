<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function view(User $user, Unit $unit): bool
    {
        return $user->canAccessProperty($unit->property);
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->ownsProperty($unit->property);
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $user->ownsProperty($unit->property);
    }

    /** Créer un bail sur ce logement (F30, permission « baux »). */
    public function manageLeases(User $user, Unit $unit): bool
    {
        return $user->canAccessProperty($unit->property, 'can_manage_leases');
    }
}
