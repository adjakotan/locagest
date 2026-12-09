<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = ['owner_id', 'user_id', 'full_name', 'phone', 'email', 'id_number', 'emergency_contact'];

    protected $hidden = ['invitation_token'];

    protected function casts(): array
    {
        return ['invitation_expires_at' => 'datetime'];
    }

    /**
     * RG01 : locataires visibles. Propriétaire : les siens. Gestionnaire : ceux qui ont un bail
     * dans un bien attribué, plus ceux des propriétaires qui lui confient les baux (pour en créer).
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isOwner()) {
            return $query->where('tenants.owner_id', $user->id);
        }
        if ($user->isManager()) {
            return $query->where(fn ($q) => $q
                ->whereIn('tenants.owner_id', $user->ownerIds('can_manage_leases'))
                ->orWhereHas('leases.unit.property', fn ($p) => $p->visibleTo($user)));
        }

        return $query->whereRaw('1 = 0');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', LeaseStatus::Active)->latestOfMany();
    }

    public function invoices(): HasManyThrough
    {
        return $this->hasManyThrough(Invoice::class, Lease::class);
    }

    /** F22 / F72 : solde dû = total des factures non soldées − déjà payé. */
    public function balanceDue(): int
    {
        return (int) $this->invoices()
            ->where('invoices.status', '!=', InvoiceStatus::Paid)
            ->sum(\DB::raw('invoices.amount_due - invoices.amount_paid'));
    }
}
