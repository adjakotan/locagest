<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

/**
 * RG01 / R1 / R10 : un propriétaire ne voit que ses biens ; un gestionnaire ne voit que les biens
 * qui lui sont attribués et n'y fait que ce que ses permissions autorisent (F07).
 */
class PropertyPolicy
{
    public function view(User $user, Property $property): bool
    {
        return $user->canAccessProperty($property);
    }

    /** Modifier le bien, ses logements, ses gestionnaires, ses budgets, retirer de l'argent : propriétaire seulement. */
    public function update(User $user, Property $property): bool
    {
        return $user->ownsProperty($property);
    }

    public function delete(User $user, Property $property): bool
    {
        return $user->ownsProperty($property);
    }

    public function recordPayments(User $user, Property $property): bool
    {
        return $user->canAccessProperty($property, 'can_record_payments');
    }

    public function recordExpenses(User $user, Property $property): bool
    {
        return $user->canAccessProperty($property, 'can_record_expenses');
    }

    public function manageLeases(User $user, Property $property): bool
    {
        return $user->canAccessProperty($property, 'can_manage_leases');
    }

    public function handleMaintenance(User $user, Property $property): bool
    {
        return $user->canAccessProperty($property, 'can_handle_maintenance');
    }
}
