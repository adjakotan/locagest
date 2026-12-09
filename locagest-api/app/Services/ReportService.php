<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\Fund;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\PaymentStatus;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rapports financiers (F112–F115, RG14, RG23).
 * Résultat net = encaissements confirmés − dépenses validées non refacturées.
 */
class ReportService
{
    /**
     * @param  Collection<int, int>  $propertyIds
     */
    public function financial(Collection $propertyIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = [$from->toDateString(), $to->toDateString().' 23:59:59'];
        $properties = Property::whereIn('id', $propertyIds)->with('units')->orderBy('name')->get();

        // Encaissements confirmés (RG17), rattachés au logement via la facture.
        $payments = Payment::query()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('leases', 'leases.id', '=', 'invoices.lease_id')
            ->join('units', 'units.id', '=', 'leases.unit_id')
            ->whereIn('units.property_id', $propertyIds)
            ->where('payments.status', PaymentStatus::Confirmed)
            ->whereBetween('payments.paid_at', $range)
            ->get(['payments.amount', 'payments.paid_at', 'units.id as unit_id', 'units.property_id']);

        // Dépenses validées (RG15).
        $expenses = Expense::whereIn('property_id', $propertyIds)
            ->where('status', ExpenseStatus::Approved)
            ->whereBetween('spent_at', $range)
            ->with('category')
            ->get();
        $own = $expenses->where('rebill_mode', 'none'); // RG23 : la refacturation n'est qu'une avance

        // Par mois
        $months = [];
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $collected = (int) $payments->filter(fn ($p) => substr((string) $p->paid_at, 0, 7) === $key)->sum('amount');
            $spent = (int) $expenses->filter(fn ($e) => $e->spent_at->format('Y-m') === $key)->sum('amount');
            $ownSpent = (int) $own->filter(fn ($e) => $e->spent_at->format('Y-m') === $key)->sum('amount');
            $months[] = [
                'month' => $key,
                'label' => ucfirst($m->locale('fr')->translatedFormat('F Y')),
                'collected' => $collected,
                'expenses' => $spent,
                'rebilled_expenses' => $spent - $ownSpent,
                'net' => $collected - $ownSpent,
            ];
        }

        // Par bien et par logement (RG14 : dépenses communes réparties au prorata du loyer)
        $byProperty = $properties->map(function (Property $property) use ($payments, $own) {
            $units = $property->units->sortBy('label')->values();
            $rents = $this->currentRents($units);
            $common = (int) $own->where('property_id', $property->id)->whereNull('unit_id')->sum('amount');
            $commonShares = RebillingService::split($common, $rents);

            $unitRows = $units->map(function (Unit $unit) use ($payments, $own, $commonShares, $rents) {
                $collected = (int) $payments->where('unit_id', $unit->id)->sum('amount');
                $direct = (int) $own->where('unit_id', $unit->id)->sum('amount');
                $commonShare = $commonShares[$unit->id] ?? 0;
                $net = $collected - $direct - $commonShare;

                return [
                    'id' => $unit->id,
                    'label' => $unit->label,
                    'rent' => $rents[$unit->id] ?? 0,
                    'collected' => $collected,
                    'direct_expenses' => $direct,
                    'common_share' => $commonShare,
                    'net' => $net,
                    'margin' => $collected > 0 ? (int) round($net * 100 / $collected) : null,
                ];
            })->values();

            $collected = (int) $payments->where('property_id', $property->id)->sum('amount');
            $ownSpent = (int) $own->where('property_id', $property->id)->sum('amount');

            return [
                'id' => $property->id,
                'name' => $property->name,
                'collected' => $collected,
                'expenses' => $ownSpent,
                'common_expenses' => $common,
                'net' => $collected - $ownSpent,
                'units' => $unitRows,
            ];
        })->values();

        // Dépenses par catégorie
        $byCategory = $expenses->groupBy(fn ($e) => $e->category->name)
            ->map(fn ($g, $name) => ['category' => $name, 'amount' => (int) $g->sum('amount'), 'rebilled' => (int) $g->where('rebill_mode', '!=', 'none')->sum('amount')])
            ->sortByDesc('amount')->values();

        // Prévu / réalisé (F111) sur les budgets qui chevauchent la période
        $budgets = Budget::whereIn('property_id', $propertyIds)
            ->whereBetween('year', [$from->year, $to->year])
            ->with(['property', 'category'])->get()
            ->filter(function (Budget $b) use ($from, $to) {
                [$bf, $bt] = $b->periodBounds();

                return $bf->lte($to) && $bt->gte($from);
            })
            ->map(fn (Budget $b) => $this->budgetRow($b))->values();

        $totalCollected = (int) $payments->sum('amount');
        $totalOwn = (int) $own->sum('amount');

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => [
                'collected' => $totalCollected,
                'expenses' => (int) $expenses->sum('amount'),
                'rebilled_expenses' => (int) $expenses->sum('amount') - $totalOwn,
                'net' => $totalCollected - $totalOwn,
                'billed' => (int) Invoice::whereHas('lease.unit', fn ($q) => $q->whereIn('property_id', $propertyIds))
                    ->whereBetween('period', [$from->startOfMonth()->toDateString(), $to->toDateString()])->sum('amount_due'),
            ],
            'months' => $months,
            'properties' => $byProperty,
            'categories' => $byCategory,
            'budgets' => $budgets,
            'deposits' => $this->deposits($propertyIds),
        ];
    }

    public function budgetRow(Budget $b): array
    {
        $spent = $b->spent();

        return [
            'id' => $b->id,
            'property' => ['id' => $b->property->id, 'name' => $b->property->name],
            'category' => ['id' => $b->category->id, 'name' => $b->category->name],
            'year' => $b->year,
            'month' => $b->month,
            'period_label' => $b->periodLabel(),
            'amount' => $b->amount,
            'spent' => $spent,
            'remaining' => $b->amount - $spent,
            'percent' => $b->percent($spent),
        ];
    }

    /** F114 / RG19 : cautions détenues (baux en cours), suivies à part de la caisse. */
    public function deposits(Collection $propertyIds): array
    {
        $leases = Lease::with(['tenant', 'unit.property'])
            ->where('status', LeaseStatus::Active)
            ->where('deposit_amount', '>', 0)
            ->whereHas('unit', fn ($q) => $q->whereIn('property_id', $propertyIds))
            ->get()
            ->sortBy(fn ($l) => $l->unit->property->name.' '.$l->unit->label)->values();

        return [
            'total' => (int) $leases->sum('deposit_amount'),
            'items' => $leases->map(fn (Lease $l) => [
                'lease_id' => $l->id,
                'tenant' => $l->tenant->full_name,
                'unit' => $l->unit->label,
                'property' => $l->unit->property->name,
                'amount' => $l->deposit_amount,
                'since' => $l->start_date->toDateString(),
            ])->all(),
        ];
    }

    /**
     * F112 : prévision de trésorerie du mois prochain — encaissements attendus (factures non soldées
     * et loyers du mois à venir) face aux dépenses récurrentes prévues et aux dépenses en attente.
     */
    public function forecast(Property $property, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $next = $today->addMonthNoOverflow()->startOfMonth();
        $balances = ['main' => $property->balance(Fund::Main), 'reserve' => $property->balance(Fund::Reserve)];
        $rate = $property->reserve_rate;

        $unpaid = (int) Invoice::whereHas('lease.unit', fn ($q) => $q->where('property_id', $property->id))
            ->where('status', '!=', InvoiceStatus::Paid)
            ->selectRaw('COALESCE(SUM(amount_due - amount_paid),0) as s')->value('s');

        $activeLeases = Lease::where('status', LeaseStatus::Active)
            ->whereHas('unit', fn ($q) => $q->where('property_id', $property->id))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $next->toDateString()))
            ->get();
        // Loyers du mois prochain pas encore facturés.
        $invoicedNext = Invoice::whereIn('lease_id', $activeLeases->pluck('id'))->whereDate('period', $next->toDateString())->pluck('lease_id');
        $nextRents = (int) $activeLeases->whereNotIn('id', $invoicedNext)->sum('rent_amount');

        $recurring = RecurringExpense::with('category')->where('property_id', $property->id)->where('active', true)->get();
        $pending = Expense::where('property_id', $property->id)->where('status', ExpenseStatus::Pending)->get();

        $outMain = (int) $recurring->where('funded_from', Fund::Main)->sum('amount') + (int) $pending->where('funded_from', Fund::Main)->sum('amount');
        $outReserve = (int) $recurring->where('funded_from', Fund::Reserve)->sum('amount') + (int) $pending->where('funded_from', Fund::Reserve)->sum('amount');

        $expectedIn = $unpaid + $nextRents;
        $inReserve = intdiv($expectedIn * $rate, 100);
        $inMain = $expectedIn - $inReserve;

        $projectedMain = $balances['main'] + $inMain - $outMain;
        $projectedReserve = $balances['reserve'] + $inReserve - $outReserve;
        // Scénario prudent : aucun encaissement ne rentre.
        $worstMain = $balances['main'] - $outMain;

        return [
            'property' => ['id' => $property->id, 'name' => $property->name, 'reserve_rate' => $rate],
            'month' => $next->format('Y-m'),
            'month_label' => ucfirst($next->locale('fr')->translatedFormat('F Y')),
            'balances' => $balances,
            'expected_in' => ['unpaid_invoices' => $unpaid, 'next_rents' => $nextRents, 'total' => $expectedIn, 'main' => $inMain, 'reserve' => $inReserve],
            'expected_out' => [
                'recurring' => $recurring->map(fn ($r) => ['id' => $r->id, 'label' => $r->description ?: $r->category->name, 'amount' => $r->amount, 'fund' => $r->funded_from->value])->values(),
                'pending_count' => $pending->count(),
                'pending_total' => (int) $pending->sum('amount'),
                'main' => $outMain,
                'reserve' => $outReserve,
                'total' => $outMain + $outReserve,
            ],
            'projected' => ['main' => $projectedMain, 'reserve' => $projectedReserve],
            'worst_case_main' => $worstMain,
            'sufficient' => $worstMain >= 0 && $projectedReserve >= 0,
        ];
    }

    /** Loyer de référence de chaque logement : bail en cours, sinon loyer par défaut (RG14). */
    private function currentRents(Collection $units): array
    {
        $active = Lease::whereIn('unit_id', $units->pluck('id'))->where('status', LeaseStatus::Active)->pluck('rent_amount', 'unit_id');

        return $units->mapWithKeys(fn (Unit $u) => [$u->id => (int) ($active[$u->id] ?? $u->default_rent)])->all();
    }
}
