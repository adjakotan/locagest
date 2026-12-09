<?php

namespace App\Notifications;

use App\Models\Expense;

/** F108 / US 3.3 : le gestionnaire est informé de la décision du propriétaire sur sa dépense. */
class ExpenseProcessed extends LocaGestNotification
{
    public function __construct(public Expense $expense, public bool $approved) {}

    protected function title(): string
    {
        return ($this->approved ? 'Dépense validée' : 'Dépense refusée').' — '.self::money($this->expense->amount);
    }

    protected function body(): string
    {
        $e = $this->expense->loadMissing(['category', 'property', 'approver']);
        $base = 'Votre dépense « '.($e->description ?: $e->category->name).' » sur '.$e->property->name;

        return $this->approved
            ? $base.' a été validée par '.$e->approver?->name.' : elle est payée par la '.mb_strtolower($e->funded_from->label()).'.'
            : $base.' a été refusée par '.$e->approver?->name.($e->reject_reason ? ' : '.$e->reject_reason : '').'. Elle ne sera pas payée.';
    }

    protected function path(): string
    {
        return '/owner/expenses';
    }

    protected function level(): string
    {
        return $this->approved ? 'success' : 'danger';
    }
}
