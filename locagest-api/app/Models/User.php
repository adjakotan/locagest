<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'role',
        'account_type', 'company_name', 'company_ifu', 'approval_threshold',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['role' => 'owner'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'account_type' => AccountType::class,
            'approval_threshold' => 'integer',
        ];
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'owner_id');
    }

    /** Fiche locataire liée à ce compte (rôle tenant). */
    public function tenantProfile(): HasOne
    {
        return $this->hasOne(Tenant::class, 'user_id');
    }

    /** Biens confiés à ce gestionnaire (F06), avec ses permissions (F07). */
    public function managedProperties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'property_managers')
            ->withPivot(array_keys(PropertyManager::PERMISSIONS))
            ->withTimestamps();
    }

    public function managerAssignments(): HasMany
    {
        return $this->hasMany(PropertyManager::class);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function isManager(): bool
    {
        return $this->role === Role::Manager;
    }

    public function isTenant(): bool
    {
        return $this->role === Role::Tenant;
    }

    /**
     * RG01 : un propriétaire n'accède qu'à ses propres biens ; un gestionnaire seulement
     * aux biens qui lui sont attribués et, si $permission est donnée, avec cette permission (F07).
     */
    public function canAccessProperty(Property $property, ?string $permission = null): bool
    {
        if ($this->isOwner()) {
            return $property->owner_id === $this->id;
        }
        if ($this->isManager()) {
            $query = PropertyManager::where('property_id', $property->id)->where('user_id', $this->id);
            if ($permission) {
                $query->where($permission, true);
            }

            return $query->exists();
        }

        return false;
    }

    /** Propriétaire d'un bien (pas un gestionnaire) : retraits, budgets, gestionnaires, suppression. */
    public function ownsProperty(Property $property): bool
    {
        return $this->isOwner() && $property->owner_id === $this->id;
    }

    /** Identifiants des propriétaires pour lesquels l'utilisateur travaille (lui-même, ou ceux qui l'ont délégué). */
    public function ownerIds(?string $permission = null): array
    {
        if ($this->isOwner()) {
            return [$this->id];
        }
        if ($this->isManager()) {
            return Property::whereIn('id', PropertyManager::where('user_id', $this->id)
                ->when($permission, fn ($q) => $q->where($permission, true))->select('property_id'))
                ->distinct()->pluck('owner_id')->all();
        }

        return [];
    }
}
