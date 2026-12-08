<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\LateSummary;
use Illuminate\Console\Command;

/** F91 : récapitulatif hebdomadaire des retards (le lundi à 08:30). */
class SendLateSummary extends Command
{
    protected $signature = 'invoices:late-summary';

    protected $description = 'Envoie à chaque propriétaire le récapitulatif de ses factures en retard';

    public function handle(): int
    {
        $sent = 0;
        Invoice::with(['lease.tenant', 'lease.unit.property'])
            ->where('status', InvoiceStatus::Late)
            ->orderBy('due_date')
            ->get()
            ->groupBy(fn (Invoice $i) => $i->lease->unit->property->owner_id)
            ->each(function ($invoices, $ownerId) use (&$sent) {
                $rows = $invoices->map(fn (Invoice $i) => [
                    'tenant' => $i->lease->tenant->full_name,
                    'unit' => $i->lease->unit->label,
                    'property' => $i->lease->unit->property->name,
                    'remaining' => $i->remaining(),
                    'days' => (int) $i->due_date->diffInDays(today()),
                ])->values()->all();
                User::find($ownerId)?->notify(new LateSummary($rows));
                $sent++;
            });
        $this->info("$sent récapitulatif(s) envoyé(s).");

        return self::SUCCESS;
    }
}
