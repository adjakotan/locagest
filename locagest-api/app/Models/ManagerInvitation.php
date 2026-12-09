<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F06 : invitation d'un gestionnaire (lien à usage unique, valable 7 jours). */
class ManagerInvitation extends Model
{
    protected $fillable = ['owner_id', 'property_id', 'email', 'name', 'token', 'expires_at', 'accepted_at',
        'can_record_payments', 'can_record_expenses', 'can_manage_leases', 'can_handle_maintenance'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            ...array_fill_keys(array_keys(PropertyManager::PERMISSIONS), 'boolean'),
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function permissions(): array
    {
        return collect(PropertyManager::PERMISSIONS)->keys()->mapWithKeys(fn ($p) => [$p => (bool) $this->{$p}])->all();
    }

    public function isUsable(): bool
    {
        return ! $this->accepted_at && $this->expires_at->isFuture();
    }
}
