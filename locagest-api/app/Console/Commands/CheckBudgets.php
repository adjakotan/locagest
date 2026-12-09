<?php

namespace App\Console\Commands;

use App\Services\BudgetService;
use Illuminate\Console\Command;

/** §6 / F111 : chaque jour à 07:00, alerte au passage de 80 % puis 100 % d'un budget. */
class CheckBudgets extends Command
{
    protected $signature = 'budgets:check';

    protected $description = 'Compare les dépenses validées aux budgets et notifie le propriétaire (80 % / 100 %)';

    public function handle(BudgetService $budgets): int
    {
        $this->info($budgets->check().' alerte(s) envoyée(s).');

        return self::SUCCESS;
    }
}
