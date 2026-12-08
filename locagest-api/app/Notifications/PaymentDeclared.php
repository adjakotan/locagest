<?php

namespace App\Notifications;

use App\Models\Payment;

/** F95 / R18 : le propriétaire et les gestionnaires « paiements » sont prévenus d'un paiement déclaré. */
class PaymentDeclared extends LocaGestNotification
{
    public function __construct(public Payment $payment) {}

    protected function title(): string
    {
        return 'Paiement déclaré à confirmer — '.$this->payment->invoice->invoice_number;
    }

    protected function body(): string
    {
        $invoice = $this->payment->invoice;

        return $invoice->lease->tenant->full_name.' déclare avoir payé '.self::money($this->payment->amount).' ('.$this->payment->method->label()
            .') pour la facture '.$invoice->invoice_number.'. Ce paiement n\'entre dans la caisse qu\'après confirmation.';
    }

    protected function path(): string
    {
        return '/owner/payments';
    }

    protected function actionLabel(): string
    {
        return 'Voir les paiements à confirmer';
    }

    protected function level(): string
    {
        return 'warning';
    }
}
