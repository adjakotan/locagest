<?php

namespace App\Http\Resources;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'label' => $this->label,
            'amount' => $this->amount,
            'created_at' => $this->created_at?->toDateString(),
            // F74 : justificatif d'une charge refacturée (dépense d'origine et sa répartition).
            'rebill' => $this->expense_id ? $this->rebillInfo() : null,
        ];
    }

    private function rebillInfo(): ?array
    {
        $expense = Expense::with(['category', 'unit', 'rebillShares'])->find($this->expense_id);
        if (! $expense) {
            return null;
        }

        return [
            'expense_total' => $expense->amount,
            'category' => $expense->category->name,
            'description' => $expense->description,
            'supplier' => $expense->supplier,
            'spent_at' => $expense->spent_at->toDateString(),
            'mode' => $expense->rebill_mode,
            'mode_label' => ['equal' => 'À parts égales', 'by_rent' => 'Au prorata du loyer', 'single' => 'À votre seule charge'][$expense->rebill_mode] ?? '',
            'shares_count' => $expense->rebillShares->where('status', '!=', 'cancelled')->count(),
        ];
    }
}
