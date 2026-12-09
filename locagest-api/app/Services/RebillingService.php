<?php

namespace App\Services;

use App\Enums\InvoiceItemType;
use App\Enums\LeaseStatus;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\RebillShare;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Refacturation (F106, F107, RG23, RG24) : répartition d'une dépense sur les baux,
 * parts mises en attente puis ajoutées aux prochaines factures par invoices:generate.
 */
class RebillingService
{
    /**
     * RG24 : répartit $amount selon des poids entiers ; l'arrondi au franc près va sur la dernière part,
     * pour que la somme des parts soit exactement égale au montant.
     *
     * @param  array<int|string, int>  $weights  clé => poids
     * @return array<int|string, int> clé => part
     */
    public static function split(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        if ($total <= 0 || $weights === []) {
            return [];
        }
        $keys = array_keys($weights);
        $shares = [];
        $allocated = 0;
        foreach ($keys as $i => $key) {
            if ($i === count($keys) - 1) {
                $shares[$key] = $amount - $allocated;
            } else {
                $shares[$key] = intdiv($amount * $weights[$key], $total);
                $allocated += $shares[$key];
            }
        }

        return $shares;
    }

    /** Baux concernés par la refacturation d'une dépense. Lève une erreur si aucun. */
    public function targetLeases(int $propertyId, string $mode, ?int $leaseId): Collection
    {
        if ($mode === 'single') {
            $lease = Lease::with('unit')->whereKey($leaseId)->where('status', LeaseStatus::Active)->first();
            if (! $lease || $lease->unit->property_id !== $propertyId) {
                throw ValidationException::withMessages(['rebill_lease_id' => 'Choisissez un bail en cours de ce bien.']);
            }

            return collect([$lease]);
        }

        $leases = Lease::query()->where('status', LeaseStatus::Active)
            ->whereHas('unit', fn ($q) => $q->where('property_id', $propertyId))
            ->orderBy('id')->get();
        if ($leases->isEmpty()) {
            throw ValidationException::withMessages(['rebill_mode' => 'Aucun bail en cours sur ce bien : impossible de refacturer.']);
        }

        return $leases;
    }

    /** Calcule et enregistre les parts d'une dépense validée (en attente de facturation). */
    public function createShares(Expense $expense): Collection
    {
        if (! $expense->isRebilled()) {
            return collect();
        }
        $leases = $this->targetLeases($expense->property_id, $expense->rebill_mode, $expense->rebill_lease_id);
        $weights = $leases->mapWithKeys(fn (Lease $l) => [$l->id => $expense->rebill_mode === 'by_rent' ? $l->rent_amount : 1])->all();

        return collect(self::split($expense->amount, $weights))
            ->map(fn (int $amount, int $leaseId) => RebillShare::create([
                'expense_id' => $expense->id,
                'lease_id' => $leaseId,
                'amount' => $amount,
                'status' => 'pending',
            ]))->values();
    }

    /** Ajoute à une facture les parts en attente de son bail (appelé par invoices:generate). */
    public function attachPendingShares(Invoice $invoice): int
    {
        $shares = RebillShare::with('expense.category')
            ->where('lease_id', $invoice->lease_id)->where('status', 'pending')
            ->lockForUpdate()->get();

        foreach ($shares as $share) {
            $e = $share->expense;
            $count = $e->rebillShares()->count();
            $label = ($e->rebill_mode === 'single' ? 'Refacturation — ' : 'Charges communes refacturées — ')
                .$e->category->name.($e->description ? ' : '.mb_substr($e->description, 0, 80) : '')
                .($count > 1 ? ' (part de '.number_format($e->amount, 0, ',', ' ').' FCFA répartie sur '.$count.')' : '');
            $item = $invoice->items()->create([
                'type' => $e->rebill_mode === 'single' ? InvoiceItemType::Damage : InvoiceItemType::SharedCharge,
                'label' => mb_substr($label, 0, 255),
                'amount' => $share->amount,
                'expense_id' => $e->id,
            ]);
            $share->update(['status' => 'billed', 'invoice_item_id' => $item->id]);
        }

        return $shares->count();
    }

    /** Annulation de la dépense : les parts pas encore facturées sont annulées (les lignes facturées restent, RG25). */
    public function cancelPending(Expense $expense): int
    {
        return RebillShare::where('expense_id', $expense->id)->where('status', 'pending')->update(['status' => 'cancelled']);
    }
}
