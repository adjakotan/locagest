<?php

namespace App\Services;

use App\Enums\Role;
use App\Mail\ManagerInvitationMail;
use App\Models\ManagerInvitation;
use App\Models\Property;
use App\Models\PropertyManager;
use App\Models\User;
use App\Notifications\PropertyAssigned;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** F06–F08 : invitation, permissions et retrait des gestionnaires. */
class ManagerService
{
    /**
     * Attribue un bien à un gestionnaire. S'il a déjà un compte gestionnaire, l'attribution est immédiate ;
     * sinon une invitation (lien signé à usage unique, 7 jours) lui est envoyée.
     *
     * @return array{status: 'assigned'|'invited', url: ?string}
     */
    public function invite(Property $property, string $email, ?string $name, array $permissions, User $by): array
    {
        $email = mb_strtolower(trim($email));
        $permissions = $this->normalize($permissions);
        $user = User::where('email', $email)->first();

        if ($user) {
            if (! $user->isManager()) {
                throw ValidationException::withMessages(['email' => 'Cet e-mail appartient déjà à un compte '.mb_strtolower($user->role->label()).' : utilisez une autre adresse pour le gestionnaire.']);
            }
            PropertyManager::updateOrCreate(['property_id' => $property->id, 'user_id' => $user->id], $permissions);
            $user->notify(new PropertyAssigned($property));
            ActivityLogger::log($by, $property, 'manager.assigned', 'Bien attribué au gestionnaire '.$user->name.' ('.$user->email.')');

            return ['status' => 'assigned', 'url' => null];
        }

        $token = Str::random(48);
        ManagerInvitation::where('property_id', $property->id)->where('email', $email)->whereNull('accepted_at')->delete();
        $invitation = ManagerInvitation::create([
            'owner_id' => $property->owner_id,
            'property_id' => $property->id,
            'email' => $email,
            'name' => $name,
            'token' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
            ...$permissions,
        ]);
        $url = rtrim(config('app.frontend_url'), '/').'/invitation/gestionnaire/'.$token;
        Mail::to($email)->send(new ManagerInvitationMail($invitation, $url));
        ActivityLogger::log($by, $property, 'manager.invited', 'Invitation envoyée au gestionnaire '.$email);

        return ['status' => 'invited', 'url' => app()->isProduction() ? null : $url];
    }

    public function findInvitation(string $token): ManagerInvitation
    {
        $invitation = ManagerInvitation::with(['owner', 'property'])->where('token', hash('sha256', $token))->first();
        if (! $invitation || ! $invitation->isUsable()) {
            abort(410, 'Ce lien d\'invitation est invalide, expiré ou déjà utilisé.');
        }

        return $invitation;
    }

    /** Création du compte gestionnaire ; toutes ses invitations en cours sont acceptées d'un coup. */
    public function accept(ManagerInvitation $invitation, array $data): User
    {
        if (User::where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Un compte existe déjà avec cet e-mail. Connectez-vous.']);
        }

        return DB::transaction(function () use ($invitation, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => Role::Manager,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            ManagerInvitation::with('property')->where('email', $invitation->email)->whereNull('accepted_at')
                ->where('expires_at', '>', now())->get()
                ->each(function (ManagerInvitation $inv) use ($user) {
                    PropertyManager::updateOrCreate(['property_id' => $inv->property_id, 'user_id' => $user->id], $inv->permissions());
                    $inv->update(['accepted_at' => now()]);
                    ActivityLogger::log($user, $inv->property, 'manager.accepted', $user->name.' a accepté l\'invitation de gestionnaire');
                });

            return $user;
        });
    }

    public function updatePermissions(Property $property, User $manager, array $permissions, User $by): PropertyManager
    {
        $assignment = PropertyManager::where('property_id', $property->id)->where('user_id', $manager->id)->firstOrFail();
        $assignment->update($this->normalize($permissions));
        ActivityLogger::log($by, $property, 'manager.permissions', 'Permissions de '.$manager->name.' modifiées : '.$this->describe($assignment->permissions()));

        return $assignment;
    }

    /** F08 : retrait ; les saisies passées du gestionnaire restent dans l'historique. */
    public function remove(Property $property, User $manager, User $by): void
    {
        PropertyManager::where('property_id', $property->id)->where('user_id', $manager->id)->delete();
        ActivityLogger::log($by, $property, 'manager.removed', 'Le gestionnaire '.$manager->name.' n\'a plus accès à ce bien');
    }

    public function normalize(array $permissions): array
    {
        return collect(PropertyManager::PERMISSIONS)->keys()
            ->mapWithKeys(fn ($p) => [$p => (bool) ($permissions[$p] ?? false)])->all();
    }

    public function describe(array $permissions): string
    {
        $on = collect(PropertyManager::PERMISSIONS)->filter(fn ($label, $key) => $permissions[$key] ?? false)->values();

        return $on->isEmpty() ? 'consultation seule' : $on->implode(', ');
    }
}
