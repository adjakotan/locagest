<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F106 / RG24 : part d'une dépense refacturée à un bail. */
class RebillShare extends Model
{
    protected $fillable = ['expense_id', 'lease_id', 'amount', 'status', 'invoice_item_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
