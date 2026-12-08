<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\RebillShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** F106 : suivi des parts refacturées (en attente, facturées, annulées). */
class RebillShareController extends Controller
{
    public function index(Request $request)
    {
        $shares = RebillShare::with(['expense.category', 'expense.property', 'lease.tenant', 'lease.unit', 'invoiceItem.invoice'])
            ->whereHas('expense', fn ($q) => $q->whereIn('property_id', Property::visibleTo($request->user())->select('id'))
                ->when($request->query('property'), fn ($q, $p) => $q->where('property_id', $p)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate($request->integer('per_page', 30));

        return JsonResource::collection($shares->through(fn (RebillShare $s) => [
            'id' => $s->id,
            'amount' => $s->amount,
            'status' => $s->status,
            'status_label' => ['pending' => 'À facturer', 'billed' => 'Facturée', 'cancelled' => 'Annulée'][$s->status],
            'expense' => [
                'id' => $s->expense->id,
                'amount' => $s->expense->amount,
                'category' => $s->expense->category->name,
                'description' => $s->expense->description,
                'spent_at' => $s->expense->spent_at->toDateString(),
                'mode' => $s->expense->rebill_mode,
                'property' => $s->expense->property->name,
            ],
            'tenant' => $s->lease->tenant->full_name,
            'unit' => $s->lease->unit->label,
            'invoice' => $s->invoiceItem?->invoice ? ['id' => $s->invoiceItem->invoice->id, 'number' => $s->invoiceItem->invoice->invoice_number] : null,
        ]));
    }
}
