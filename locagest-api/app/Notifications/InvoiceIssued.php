<?php

namespace App\Notifications;

use App\Models\Invoice;

/** F94 : le locataire est prévenu de l'émission de sa facture. */
class InvoiceIssued extends LocaGestNotification
{
    public function __construct(public Invoice $invoice) {}

    protected function title(): string
    {
        return 'Nouvelle facture '.$this->invoice->invoice_number;
    }

    protected function body(): string
    {
        return 'Votre facture de '.ucfirst($this->invoice->period->locale('fr')->translatedFormat('F Y')).' est disponible : '
            .self::money($this->invoice->amount_due).' à régler avant le '.$this->invoice->due_date->format('d/m/Y').'.';
    }

    protected function path(): string
    {
        return '/tenant/invoices/'.$this->invoice->id;
    }

    protected function actionLabel(): string
    {
        return 'Voir ma facture';
    }
}
