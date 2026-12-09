<?php

namespace App\Services;

use App\Enums\InvoiceItemType;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceLate;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Génération des factures mensuelles (F40, §6 invoices:generate).
 * Idempotente : une seule facture par bail et par mois (RG05).
 */
class InvoiceGenerator
{
    public function __construct(
        private SequenceService $sequences,
        private RebillingService $rebilling,
    ) {}

    /** Génère les factures du mois pour tous les baux actifs. Retourne le nombre de factures créées. */
    public function generateForMonth(CarbonImmutable $month): int
    {
        $created = 0;
        Lease::query()
            ->where('status', LeaseStatus::Active)
            ->where('start_date', '<=', $month->endOfMonth()->toDateString())
            ->chunkById(200, function ($leases) use ($month, &$created) {
                foreach ($leases as $lease) {
                    [, $wasCreated] = $this->generateForLease($lease, $month);
                    $created += $wasCreated ? 1 : 0;
                }
            });

        return $created;
    }

    /**
     * Crée (ou retrouve) la facture d'un bail pour un mois.
     *
     * @return array{0: Invoice|null, 1: bool} [facture, créée maintenant ?]
     */
    public function generateForLease(Lease $lease, CarbonImmutable $month): array
    {
        $period = $month->startOfMonth();

        // RG11 : pas de facture après la fin du bail ; pas avant son début.
        if ($lease->end_date && $lease->end_date->lt($period)) {
            return [null, false];
        }
        if ($lease->start_date->gt($period->endOfMonth())) {
            return [null, false];
        }

        $existing = Invoice::where('lease_id', $lease->id)->whereDate('period', $period)->first();
        if ($existing) {
            return [$existing, false];
        }

        try {
            $invoice = DB::transaction(function () use ($lease, $period) {
                $invoice = Invoice::create([
                    'lease_id' => $lease->id,
                    'invoice_number' => $this->sequences->invoiceNumber($period),
                    'period' => $period->toDateString(),
                    'issued_at' => today()->toDateString(),
                    'due_date' => $period->setDay($lease->due_day)->toDateString(),
                    'amount_due' => 0,
                    'amount_paid' => 0,
                    'status' => InvoiceStatus::Pending,
                ]);
                // RG10 : le premier mois est dû en entier en V1.
                $invoice->items()->create([
                    'type' => InvoiceItemType::Rent,
                    'label' => 'Loyer — '.$period->locale('fr')->translatedFormat('F Y'),
                    'amount' => $lease->rent_amount,
                ]);
                // §6 / F106 : parts de dépenses refacturées en attente.
                $this->rebilling->attachPendingShares($invoice);
                $invoice->recalculate();

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Exécution concurrente : la facture existe déjà (RG05).
            return [Invoice::where('lease_id', $lease->id)->whereDate('period', $period)->first(), false];
        }

        // F94 : le locataire (s'il a un compte) est prévenu de l'émission de sa facture.
        $lease->loadMissing('tenant.user');
        $lease->tenant->user?->notify(new InvoiceIssued($invoice));

        return [$invoice, true];
    }

    private function notifyLate(Invoice $invoice): void
    {
        $invoice->loadMissing(['lease.tenant.user', 'lease.unit.property.owner']);
        Notification::send($invoice->lease->unit->property->notifiables('can_record_payments'), new InvoiceLate($invoice));
        $invoice->lease->tenant->user?->notify(new InvoiceLate($invoice, forTenant: true));
    }

    /** §6 invoices:mark-late : passe en retard et ajoute la pénalité prévue au bail (une seule fois). */
    public function markLate(): int
    {
        $count = 0;
        Invoice::query()
            ->with('lease')
            ->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::Partial, InvoiceStatus::Late])
            ->whereDate('due_date', '<', today())
            ->chunkById(200, function ($invoices) use (&$count) {
                foreach ($invoices as $invoice) {
                    DB::transaction(function () use ($invoice, &$count) {
                        if ($invoice->lease->late_fee > 0
                            && ! $invoice->items()->where('type', InvoiceItemType::Penalty)->exists()) {
                            $invoice->items()->create([
                                'type' => InvoiceItemType::Penalty,
                                'label' => 'Pénalité de retard',
                                'amount' => $invoice->lease->late_fee,
                            ]);
                        }
                        $wasLate = $invoice->status === InvoiceStatus::Late;
                        $invoice->recalculate();
                        if (! $wasLate && $invoice->status === InvoiceStatus::Late) {
                            $count++;
                        }
                    });
                    // US 3.4 : alerte « loyer en retard », une seule fois par facture.
                    if ($invoice->status === InvoiceStatus::Late && ! $invoice->late_notified_at) {
                        $invoice->forceFill(['late_notified_at' => now()])->save();
                        $this->notifyLate($invoice);
                    }
                }
            });

        return $count;
    }
}
