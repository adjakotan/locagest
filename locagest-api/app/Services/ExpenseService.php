<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\MovementType;
use App\Models\Expense;
use App\Models\FundMovement;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Models\User;
use App\Notifications\ExpensePendingApproval;
use App\Notifications\ExpenseProcessed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dépenses (F102–F108, §6.2).
 * - Saisie par le propriétaire, ou par un gestionnaire sous le seuil → validée immédiatement.
 * - Saisie par un gestionnaire au-dessus du seuil du propriétaire → « en attente » (RG15),
 *   l'argent n'est réservé qu'à la validation ; un gestionnaire ne valide jamais sa propre dépense (RG16).
 * - Si la dépense est refacturée, ses parts sont calculées à la validation (RG24).
 */
class ExpenseService
{
    public function __construct(
        private CashService $cash,
        private RebillingService $rebilling,
        private BudgetService $budgets,
    ) {}

    public function record(Property $property, array $data, User $by, bool $forcePending = false): Expense
    {
        $data['rebill_mode'] ??= 'none';
        if ($data['rebill_mode'] !== 'single') {
            $data['rebill_lease_id'] = null;
        }
        // Contrôle anticipé : une dépense refacturée doit avoir des baux à qui la refacturer.
        if ($data['rebill_mode'] !== 'none') {
            $this->rebilling->targetLeases($property->id, $data['rebill_mode'], $data['rebill_lease_id'] ?? null);
        }

        $threshold = $property->owner->approval_threshold;
        $needsApproval = $forcePending || ($by->isManager() && $threshold !== null && $data['amount'] > $threshold);

        $expense = DB::transaction(function () use ($property, $data, $by, $needsApproval) {
            $expense = Expense::create([
                ...$data,
                'property_id' => $property->id,
                'status' => ExpenseStatus::Pending,
                'recorded_by' => $by->id,
            ]);

            if (! $needsApproval) {
                $this->applyApproval($expense, $by);
            }

            return $expense;
        });

        ActivityLogger::log($by, $property, 'expense.recorded', 'Dépense saisie : '.$expense->category->name.' — '.ActivityLogger::money($expense->amount)
            .($needsApproval ? ' (en attente de validation)' : ''), $expense);

        if ($needsApproval && ! $forcePending) {
            // F93 / R11 : le propriétaire est notifié.
            $property->owner->notify(new ExpensePendingApproval($expense));
        }
        if (! $needsApproval) {
            $this->budgets->check($property->id);
        }

        return $expense->fresh(['category', 'unit', 'property', 'recorder', 'approver', 'rebillShares.lease.tenant']);
    }

    /** RG21 : validation dans une transaction, caisse du bien verrouillée (R21). */
    public function approve(Expense $expense, User $by): Expense
    {
        if ($by->isManager() && $expense->recorded_by === $by->id) {
            throw ValidationException::withMessages(['expense' => 'Vous ne pouvez pas valider une dépense que vous avez vous-même saisie (RG16).']);
        }

        DB::transaction(function () use ($expense, $by) {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->status !== ExpenseStatus::Pending) {
                throw ValidationException::withMessages(['expense' => 'Seule une dépense en attente peut être validée.']);
            }
            $this->applyApproval($expense, $by);
        });

        $expense->refresh();
        $this->notifyRecorder($expense, $by, true);
        ActivityLogger::log($by, $expense->property, 'expense.approved', 'Dépense validée : '.$expense->category->name.' — '.ActivityLogger::money($expense->amount), $expense);
        $this->budgets->check($expense->property_id);

        return $expense->fresh(['category', 'unit', 'property', 'recorder', 'approver', 'rebillShares.lease.tenant']);
    }

    public function reject(Expense $expense, User $by, ?string $reason): Expense
    {
        if ($by->isManager() && $expense->recorded_by === $by->id) {
            throw ValidationException::withMessages(['expense' => 'Vous ne pouvez pas traiter une dépense que vous avez vous-même saisie (RG16).']);
        }
        if ($expense->status !== ExpenseStatus::Pending) {
            throw ValidationException::withMessages(['expense' => 'Seule une dépense en attente peut être refusée.']);
        }
        $expense->update(['status' => ExpenseStatus::Rejected, 'approved_by' => $by->id, 'approved_at' => now(), 'reject_reason' => $reason]);
        $this->notifyRecorder($expense, $by, false);
        ActivityLogger::log($by, $expense->property, 'expense.rejected', 'Dépense refusée : '.$expense->category->name.' — '.ActivityLogger::money($expense->amount).($reason ? ' ('.$reason.')' : ''), $expense);

        return $expense->fresh(['category', 'unit', 'property', 'recorder', 'approver']);
    }

    /** US 3.3 : le gestionnaire qui a saisi la dépense est informé de la décision. */
    private function notifyRecorder(Expense $expense, User $by, bool $approved): void
    {
        $recorder = $expense->recorder;
        if ($recorder && $recorder->id !== $by->id && $recorder->isManager()) {
            $recorder->notify(new ExpenseProcessed($expense->fresh(['category', 'property', 'approver']), $approved));
        }
    }

    /** Sortie de caisse + parts refacturées. À appeler dans une transaction. */
    private function applyApproval(Expense $expense, User $by): void
    {
        $property = $this->cash->lock($expense->property);
        $this->cash->withdrawFrom($property, $expense->funded_from, $expense->amount, MovementType::Expense, $by, [
            'expense_id' => $expense->id,
            'note' => $expense->description ?: $expense->category->name,
        ]);
        $expense->update(['status' => ExpenseStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()]);
        $this->rebilling->createShares($expense);
    }

    /** RG20 : annulation avec motif ; l'argent revient dans le compartiment qui avait payé. */
    public function cancel(Expense $expense, User $by, string $reason): Expense
    {
        $expense = DB::transaction(function () use ($expense, $by, $reason) {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->status === ExpenseStatus::Cancelled || $expense->status === ExpenseStatus::Rejected) {
                throw ValidationException::withMessages(['expense' => 'Cette dépense est déjà annulée.']);
            }

            if ($expense->status === ExpenseStatus::Approved) {
                $out = FundMovement::where('expense_id', $expense->id)->where('type', MovementType::Expense)->first();
                if ($out) {
                    $this->cash->movement($expense->property, $out->fund, 'in', $out->amount, MovementType::Reversal, $by, [
                        'expense_id' => $expense->id,
                        'note' => 'Annulation de la dépense — '.$reason,
                    ]);
                }
                $this->rebilling->cancelPending($expense);
            }

            $expense->update(['status' => ExpenseStatus::Cancelled, 'cancel_reason' => $reason]);

            return $expense;
        });
        ActivityLogger::log($by, $expense->property, 'expense.cancelled', 'Dépense annulée : '.$expense->category->name.' — '.ActivityLogger::money($expense->amount).' ('.$reason.')', $expense);

        return $expense;
    }

    /** F116 : dépense préparée depuis un modèle récurrent, toujours « à valider ». */
    public function fromRecurring(RecurringExpense $recurring, CarbonImmutable $period): Expense
    {
        $creator = $recurring->creator ?? $recurring->property->owner;

        return $this->record($recurring->property, [
            'unit_id' => $recurring->unit_id,
            'category_id' => $recurring->category_id,
            'recurring_expense_id' => $recurring->id,
            'amount' => $recurring->amount,
            'spent_at' => $period->setDay($recurring->day_of_month)->toDateString(),
            'method' => $recurring->method->value,
            'funded_from' => $recurring->funded_from->value,
            'supplier' => $recurring->supplier,
            'description' => ($recurring->description ?: $recurring->category->name).' — '.$period->locale('fr')->translatedFormat('F Y'),
        ], $creator, forcePending: true);
    }
}
