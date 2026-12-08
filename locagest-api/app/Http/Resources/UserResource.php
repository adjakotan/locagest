<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'account_type' => $this->account_type?->value,
            'company_name' => $this->company_name,
            'company_ifu' => $this->company_ifu,
            'approval_threshold' => $this->approval_threshold,
            // F07 : biens confiés au gestionnaire et ses permissions, pour adapter l'interface.
            'managed_properties' => $this->when($this->isManager(), fn () => $this->managerAssignments()->with('property.owner')->get()->map(fn ($a) => [
                'property_id' => $a->property_id,
                'name' => $a->property->name,
                'owner' => $a->property->owner->company_name ?: $a->property->owner->name,
                ...$a->permissions(),
            ])->values()),
        ];
    }
}
