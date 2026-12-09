<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function view(User $user, Expense $expense): bool
    {
        return $user->canAccessProperty($expense->property);
    }

    /** F108 : validation par le propriétaire, ou un gestionnaire « dépenses » (jamais sa propre saisie, RG16 — contrôlé par le service avec un message). */
    public function approve(User $user, Expense $expense): bool
    {
        return $user->canAccessProperty($expense->property, 'can_record_expenses');
    }

    public function cancel(User $user, Expense $expense): bool
    {
        return $user->canAccessProperty($expense->property, 'can_record_expenses');
    }
}
