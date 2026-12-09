<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\ManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** F06 : acceptation de l'invitation d'un gestionnaire (public, lien à usage unique). */
class ManagerInvitationController extends Controller
{
    public function __construct(private ManagerService $managers) {}

    public function show(string $token): JsonResponse
    {
        $inv = $this->managers->findInvitation($token);

        return response()->json([
            'email' => $inv->email,
            'name' => $inv->name,
            'owner' => $inv->owner->company_name ?: $inv->owner->name,
            'property' => $inv->property->name,
            'permissions' => $this->managers->describe($inv->permissions()),
        ]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $inv = $this->managers->findInvitation($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user = $this->managers->accept($inv, $data);

        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}
