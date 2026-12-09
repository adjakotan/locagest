<?php

namespace App\Console\Commands;

use App\Models\RecurringExpense;
use App\Services\ExpenseService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** §6 / F116 : chaque jour à 00:45, prépare les dépenses récurrentes du mois (à valider), une seule fois par mois. */
class PrepareRecurringExpenses extends Command
{
    protected $signature = 'expenses:recurring';

    protected $description = 'Prépare les dépenses récurrentes du mois, en attente de validation';

    public function handle(ExpenseService $expenses): int
    {
        $today = CarbonImmutable::today();
        $period = $today->startOfMonth();
        $count = 0;

        RecurringExpense::with(['property.owner', 'category', 'creator'])
            ->where('active', true)
            ->where('day_of_month', '<=', $today->day)
            ->where(fn ($q) => $q->whereNull('last_generated_period')->orWhere('last_generated_period', '<', $period->toDateString()))
            ->each(function (RecurringExpense $r) use ($expenses, $period, &$count) {
                DB::transaction(function () use ($r, $expenses, $period, &$count) {
                    $locked = RecurringExpense::whereKey($r->id)->lockForUpdate()->first();
                    if ($locked->last_generated_period && $locked->last_generated_period->gte($period)) {
                        return; // déjà préparée (exécution concurrente)
                    }
                    $expenses->fromRecurring($r, $period);
                    $locked->update(['last_generated_period' => $period->toDateString()]);
                    $count++;
                });
            });

        $this->info("$count dépense(s) récurrente(s) préparée(s).");

        return self::SUCCESS;
    }
}
