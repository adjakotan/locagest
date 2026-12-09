<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Notifications\InvoiceReminder;
use Illuminate\Console\Command;

/** §6 / F90 : chaque jour à 08:00, rappel aux locataires dont la facture arrive à échéance dans N jours. */
class SendInvoiceReminders extends Command
{
    protected $signature = 'invoices:remind {--days=3 : Nombre de jours avant l\'échéance}';

    protected $description = 'Envoie un rappel aux locataires dont la facture arrive à échéance';

    public function handle(): int
    {
        $date = today()->addDays((int) $this->option('days'))->toDateString();
        $count = 0;
        Invoice::with('lease.tenant.user')
            ->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::Partial])
            ->whereDate('due_date', $date)
            ->chunkById(200, function ($invoices) use (&$count) {
                foreach ($invoices as $invoice) {
                    if ($user = $invoice->lease->tenant->user) {
                        $user->notify(new InvoiceReminder($invoice));
                        $count++;
                    }
                }
            });
        $this->info("$count rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
