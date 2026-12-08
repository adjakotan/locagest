<?php

namespace App\Notifications;

use App\Models\Invoice;

/** F90 : rappel au locataire quelques jours avant l'échéance (invoices:remind). */
class InvoiceReminder extends LocaGestNotification
{
    public function __construct(public Invoice $invoice) {}

    protected function title(): string
    {
        return 'Rappel : échéance du '.$this->invoice->due_date->format('d/m/Y');
    }

    protected function body(): string
    {
        return 'Votre facture '.$this->invoice->invoice_number.' arrive à échéance le '.$this->invoice->due_date->format('d/m/Y')
            .'. Reste à payer : '.self::money($this->invoice->remaining()).'.';
    }

    protected function path(): string
    {
        return '/tenant/invoices/'.$this->invoice->id;
    }

    protected function actionLabel(): string
    {
        return 'Voir ma facture';
    }

    protected function level(): string
    {
        return 'warning';
    }
}
