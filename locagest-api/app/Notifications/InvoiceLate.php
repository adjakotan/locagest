<?php

namespace App\Notifications;

use App\Models\Invoice;

/** US 3.4 / F61 : alerte quand un loyer passe en retard (propriétaire, gestionnaires « paiements », locataire). */
class InvoiceLate extends LocaGestNotification
{
    public function __construct(public Invoice $invoice, public bool $forTenant = false) {}

    protected function title(): string
    {
        return $this->forTenant
            ? 'Votre loyer est en retard'
            : 'Loyer en retard — '.$this->invoice->lease->tenant->full_name;
    }

    protected function body(): string
    {
        $i = $this->invoice;
        if ($this->forTenant) {
            return 'Votre facture '.$i->invoice_number.' était à régler le '.$i->due_date->format('d/m/Y').'. Reste à payer : '.self::money($i->remaining()).'.';
        }

        return 'La facture '.$i->invoice_number.' ('.$i->lease->unit->label.', '.$i->lease->unit->property->name.') n\'est pas soldée à l\'échéance du '
            .$i->due_date->format('d/m/Y').'. Reste à percevoir : '.self::money($i->remaining()).'.';
    }

    protected function path(): string
    {
        return $this->forTenant ? '/tenant/invoices/'.$this->invoice->id : '/owner/invoices/'.$this->invoice->id;
    }

    protected function level(): string
    {
        return 'danger';
    }
}
