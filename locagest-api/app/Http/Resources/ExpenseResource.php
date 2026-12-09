<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    private const REBILL_LABELS = ['none' => 'Non refacturée', 'equal' => 'À parts égales', 'by_rent' => 'Au prorata du loyer', 'single' => 'Un seul locataire'];

    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'property' => $this->whenLoaded('property', fn () => ['id' => $this->property->id, 'name' => $this->property->name]),
            'unit' => $this->whenLoaded('unit', fn () => $this->unit ? ['id' => $this->unit->id, 'label' => $this->unit->label] : null),
            'category' => $this->whenLoaded('category', fn () => ['id' => $this->category->id, 'name' => $this->category->name]),
            'maintenance_request_id' => $this->maintenance_request_id,
            'maintenance_request' => $this->whenLoaded('maintenanceRequest', fn () => $this->maintenanceRequest ? ['id' => $this->maintenanceRequest->id, 'title' => $this->maintenanceRequest->title] : null),
            'recurring_expense_id' => $this->recurring_expense_id,
            'amount' => $this->amount,
            'spent_at' => $this->spent_at->toDateString(),
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'supplier' => $this->supplier,
            'description' => $this->description,
            'has_receipt' => $this->receipt_path !== null,
            'funded_from' => $this->funded_from->value,
            'funded_from_label' => $this->funded_from->label(),
            'rebill_mode' => $this->rebill_mode,
            'rebill_mode_label' => self::REBILL_LABELS[$this->rebill_mode] ?? $this->rebill_mode,
            'rebill_lease_id' => $this->rebill_lease_id,
            'rebill_shares' => $this->whenLoaded('rebillShares', fn () => $this->rebillShares->map(fn ($s) => [
                'id' => $s->id,
                'amount' => $s->amount,
                'status' => $s->status,
                'tenant' => $s->lease?->tenant?->full_name,
                'unit' => $s->lease?->unit?->label,
                'invoice' => $s->invoiceItem?->invoice ? ['id' => $s->invoiceItem->invoice->id, 'number' => $s->invoiceItem->invoice->invoice_number] : null,
            ])),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'recorded_by' => $this->whenLoaded('recorder', fn () => ['id' => $this->recorder->id, 'name' => $this->recorder->name]),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'approved_at' => $this->approved_at?->toDateTimeString(),
            'cancel_reason' => $this->cancel_reason,
            'reject_reason' => $this->reject_reason,
            // RG16 : l'interface sait si l'utilisateur peut valider cette dépense.
            'can_approve' => $this->status->value === 'pending' && $user
                && $user->canAccessProperty($this->property, 'can_record_expenses')
                && ! ($user->isManager() && $this->recorded_by === $user->id),
            'created_at' => $this->created_at?->toDateTimeString(),
        ];
    }
}
