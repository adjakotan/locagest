<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // les droits sont vérifiés par les Policies
    }

    /** Propriétaire de la fiche : l'utilisateur, ou pour un gestionnaire « baux », le propriétaire qui l'a délégué. */
    public function tenantOwnerId(): int
    {
        $user = $this->user();
        if ($tenant = $this->route('tenant')) {
            return $tenant->owner_id;
        }
        if ($user->isOwner()) {
            return $user->id;
        }
        $owners = $user->ownerIds('can_manage_leases');
        abort_if($owners === [], 403, 'Vous n\'avez pas la permission de gérer les baux.');

        return in_array((int) $this->input('owner_id'), $owners, true) ? (int) $this->input('owner_id') : $owners[0];
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30',
                Rule::unique('tenants', 'phone')->where('owner_id', $this->tenantOwnerId())->ignore($this->route('tenant'))],
            'owner_id' => ['nullable', 'integer'],
            'email' => ['nullable', 'email', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:50'],
            'emergency_contact' => ['nullable', 'string', 'max:255'],
        ];
    }
}
