<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** F09 : journal d'activité (propriétaire : tout ; gestionnaire : ses biens). */
class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $logs = ActivityLog::with(['user', 'property'])
            ->when($user->isOwner(), fn ($q) => $q->where('owner_id', $user->id))
            ->when($user->isManager(), fn ($q) => $q->whereIn('property_id', Property::visibleTo($user)->select('id')))
            ->when($request->query('property'), fn ($q, $p) => $q->where('property_id', $p))
            ->when($request->query('user'), fn ($q, $u) => $q->where('user_id', $u))
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', $a.'%'))
            ->latest('created_at')->latest('id')
            ->paginate($request->integer('per_page', 30));

        return JsonResource::collection($logs->through(fn (ActivityLog $l) => [
            'id' => $l->id,
            'action' => $l->action,
            'description' => $l->description,
            'user' => $l->user ? ['id' => $l->user->id, 'name' => $l->user->name, 'role' => $l->user->role->value, 'role_label' => $l->user->role->label()] : null,
            'property' => $l->property ? ['id' => $l->property->id, 'name' => $l->property->name] : null,
            'created_at' => $l->created_at?->toDateTimeString(),
        ]));
    }
}
