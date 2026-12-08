<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F06, F07 : un gestionnaire attribué à un bien, avec ses permissions. */
class PropertyManager extends Model
{
    /** Permissions par bien (§5.2) et leur libellé. */
    public const PERMISSIONS = [
        'can_record_payments' => 'Paiements',
        'can_record_expenses' => 'Dépenses',
        'can_manage_leases' => 'Baux et locataires',
        'can_handle_maintenance' => 'Signalements',
    ];

    protected $fillable = ['property_id', 'user_id', 'can_record_payments', 'can_record_expenses', 'can_manage_leases', 'can_handle_maintenance'];

    protected function casts(): array
    {
        return array_fill_keys(array_keys(self::PERMISSIONS), 'boolean');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permissions(): array
    {
        return collect(self::PERMISSIONS)->keys()->mapWithKeys(fn ($p) => [$p => (bool) $this->{$p}])->all();
    }
}
