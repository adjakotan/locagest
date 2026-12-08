<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManagerInvitation;
use App\Models\Property;
use App\Models\PropertyManager;
use App\Models\User;
use App\Services\ManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** F06–F08 : gestionnaires d'un bien et leurs permissions (propriétaire uniquement). */
class ManagerController extends Controller
{
    public function __construct(private ManagerService $managers) {}

    private function permissionRules(): array
    {
        return collect(PropertyManager::PERMISSIONS)->keys()->mapWithKeys(fn ($p) => [$p => ['sometimes', 'boolean']])->all();
    }

    /** Vue d'ensemble : tous les gestionnaires du propriétaire, leurs biens, et les invitations en cours. */
    public function overview(Request $request): JsonResponse
    {
        $owner = $request->user();
        $assignments = PropertyManager::with(['user', 'property'])
            ->whereHas('property', fn ($q) => $q->where('owner_id', $owner->id))
            ->get();

        $managers = $assignments->groupBy('user_id')->map(function ($rows) {
            $u = $rows->first()->user;

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'properties' => $rows->map(fn ($a) => ['property_id' => $a->property_id, 'name' => $a->property->name, ...$a->permissions()])->sortBy('name')->values(),
            ];
        })->sortBy('name')->values();

        $invitations = ManagerInvitation::with('property')->where('owner_id', $owner->id)->whereNull('accepted_at')
            ->latest()->get()
            ->map(fn ($i) => [
                'id' => $i->id,
                'email' => $i->email,
                'name' => $i->name,
                'property' => ['id' => $i->property->id, 'name' => $i->property->name],
                'expires_at' => $i->expires_at->toDateString(),
                'expired' => $i->expires_at->isPast(),
                ...$i->permissions(),
            ]);

        return response()->json(['managers' => $managers, 'invitations' => $invitations, 'permissions' => PropertyManager::PERMISSIONS]);
    }

    public function index(Property $property): JsonResponse
    {
        $this->authorize('view', $property);

        return response()->json(['data' => $property->managerAssignments()->with('user')->get()->map(fn ($a) => [
            'id' => $a->user->id, 'name' => $a->user->name, 'email' => $a->user->email, 'phone' => $a->user->phone, ...$a->permissions(),
        ])]);
    }

    /** F06 : inviter (ou attribuer directement) un gestionnaire. */
    public function store(Request $request, Property $property): JsonResponse
    {
        $this->authorize('update', $property);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            ...$this->permissionRules(),
        ]);
        if (mb_strtolower($data['email']) === mb_strtolower($request->user()->email)) {
            return response()->json(['message' => 'Vous ne pouvez pas vous inviter vous-même.', 'errors' => ['email' => ['Vous ne pouvez pas vous inviter vous-même.']]], 422);
        }
        $result = $this->managers->invite($property, $data['email'], $data['name'] ?? null, $data, $request->user());

        return response()->json([
            'message' => $result['status'] === 'assigned'
                ? 'Le bien a été attribué à ce gestionnaire.'
                : 'Invitation envoyée à '.$data['email'].'.',
            ...$result,
        ], 201);
    }

    /** F07 : modifier les permissions. */
    public function update(Request $request, Property $property, User $manager): JsonResponse
    {
        $this->authorize('update', $property);
        $data = $request->validate($this->permissionRules());
        $a = $this->managers->updatePermissions($property, $manager, $data, $request->user());

        return response()->json(['message' => 'Permissions mises à jour.', 'data' => $a->permissions()]);
    }

    /** F08 : retirer un bien à un gestionnaire. */
    public function destroy(Request $request, Property $property, User $manager): JsonResponse
    {
        $this->authorize('update', $property);
        $this->managers->remove($property, $manager, $request->user());

        return response()->json(['message' => 'Le gestionnaire n\'a plus accès à ce bien. Ses saisies passées restent dans l\'historique.']);
    }

    public function cancelInvitation(Request $request, ManagerInvitation $invitation): JsonResponse
    {
        abort_unless($invitation->owner_id === $request->user()->id, 403);
        abort_if($invitation->accepted_at !== null, 422, 'Cette invitation a déjà été acceptée.');
        $invitation->delete();

        return response()->json(['message' => 'Invitation annulée.']);
    }
}
