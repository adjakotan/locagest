<?php

namespace App\Models;

use App\Enums\Fund;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F116 : modèle de dépense préparée chaque mois (à valider). */
class RecurringExpense extends Model
{
    protected $fillable = ['property_id', 'unit_id', 'category_id', 'amount', 'day_of_month', 'method', 'funded_from',
        'supplier', 'description', 'active', 'last_generated_period', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'day_of_month' => 'integer',
            'method' => PaymentMethod::class,
            'funded_from' => Fund::class,
            'active' => 'boolean',
            'last_generated_period' => 'date',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
