<?php

namespace App\Services;

use App\Models\Budget;
use App\Notifications\BudgetThresholdReached;
use Carbon\CarbonImmutable;

/** F111, F93 : budgets — comparaison prévu / réalisé et alertes à 80 % puis 100 %. */
class BudgetService
{
    /** Contrôle les budgets en cours (de l'année, ou du mois) ; renvoie le nombre d'alertes envoyées. */
    public function check(?int $propertyId = null, ?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $sent = 0;
        Budget::with(['property.owner', 'category'])
            ->where('year', $today->year)
            ->where(fn ($q) => $q->whereNull('month')->orWhere('month', $today->month))
            ->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
            ->each(function (Budget $budget) use (&$sent) {
                $spent = $budget->spent();
                $percent = $budget->percent($spent);
                foreach ([100 => 'alerted_100_at', 80 => 'alerted_80_at'] as $level => $column) {
                    if ($percent >= $level && ! $budget->{$column}) {
                        // Au passage direct à 100 %, on n'envoie pas en plus l'alerte 80 %.
                        $budget->forceFill(['alerted_80_at' => $budget->alerted_80_at ?? now(), $column => now()])->save();
                        $budget->property->owner?->notify(new BudgetThresholdReached($budget, $spent, $level));
                        $sent++;
                        break;
                    }
                }
            });

        return $sent;
    }
}
