<?php

namespace App\Models;

use App\Enums\Fund;
use App\Enums\UnitStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Property extends Model
{
    use HasFactory;

    protected $fillable = ['owner_id', 'name', 'address', 'city', 'neighborhood', 'description', 'reserve_rate'];

    protected $attributes = ['reserve_rate' => 10];

    protected function casts(): array
    {
        return ['reserve_rate' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function fundMovements(): HasMany
    {
        return $this->hasMany(FundMovement::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'property_managers')
            ->withPivot(array_keys(PropertyManager::PERMISSIONS))
            ->withTimestamps();
    }

    public function managerAssignments(): HasMany
    {
        return $this->hasMany(PropertyManager::class);
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /** Biens visibles par l'utilisateur (RG01) ; pour un gestionnaire, éventuellement avec une permission (F07). */
    public function scopeVisibleTo(Builder $query, User $user, ?string $permission = null): Builder
    {
        if ($user->isManager()) {
            return $query->whereIn('properties.id', PropertyManager::where('user_id', $user->id)
                ->when($permission, fn ($q) => $q->where($permission, true))
                ->select('property_id'));
        }
        if ($user->isOwner()) {
            return $query->where('properties.owner_id', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    /** Utilisateurs à prévenir pour ce bien : le propriétaire + les gestionnaires ayant la permission. */
    public function notifiables(?string $permission = null): Collection
    {
        $managers = $permission
            ? $this->managers()->wherePivot($permission, true)->get()
            : collect();

        return collect([$this->owner])->filter()->merge($managers)->unique('id')->values();
    }

    /** F14 : taux d'occupation en % (entier). */
    public function occupancyRate(): int
    {
        $total = $this->units_count ?? $this->units()->count();
        if ($total === 0) {
            return 0;
        }
        $occupied = $this->occupied_units_count ?? $this->units()->where('status', UnitStatus::Occupied)->count();

        return (int) round($occupied * 100 / $total);
    }

    /** Solde d'un compartiment de la caisse = entrées − sorties (§5.3). */
    public function balance(Fund $fund): int
    {
        $row = $this->fundMovements()
            ->where('fund', $fund)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END),0) - COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END),0) AS balance")
            ->first();

        return (int) ($row->balance ?? 0);
    }
}
