<?php

namespace App\Notifications;

use App\Models\Budget;

/** F111 / F93 : budget atteint à 80 % ou dépassé (100 %). */
class BudgetThresholdReached extends LocaGestNotification
{
    public function __construct(public Budget $budget, public int $spent, public int $level) {}

    protected function title(): string
    {
        return ($this->level >= 100 ? 'Budget dépassé' : 'Budget utilisé à 80 %').' — '.$this->budget->category->name;
    }

    protected function body(): string
    {
        return 'Budget « '.$this->budget->category->name.' » de '.$this->budget->property->name.' ('.$this->budget->periodLabel().') : '
            .self::money($this->spent).' dépensés sur '.self::money($this->budget->amount).' prévus ('.$this->budget->percent($this->spent).' %).';
    }

    protected function path(): string
    {
        return '/owner/budgets';
    }

    protected function level(): string
    {
        return $this->level >= 100 ? 'danger' : 'warning';
    }
}
