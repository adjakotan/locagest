<?php

namespace App\Notifications;

use App\Models\Payment;

/** F94 : le locataire est prévenu de la confirmation ou du refus de son paiement déclaré. */
class PaymentProcessed extends LocaGestNotification
{
    public function __construct(public Payment $payment, public bool $confirmed) {}

    protected function title(): string
    {
        return $this->confirmed ? 'Paiement confirmé' : 'Paiement refusé';
    }

    protected function body(): string
    {
        $base = 'Votre paiement de '.self::money($this->payment->amount).' pour la facture '.$this->payment->invoice->invoice_number;

        return $this->confirmed
            ? $base.' a été confirmé.'.($this->payment->receipt_number ? ' Votre quittance '.$this->payment->receipt_number.' est disponible.' : '')
            : $base.' a été refusé'.($this->payment->cancel_reason ? ' : '.$this->payment->cancel_reason : '').'.';
    }

    protected function path(): string
    {
        return '/tenant/invoices/'.$this->payment->invoice_id;
    }

    protected function level(): string
    {
        return $this->confirmed ? 'success' : 'danger';
    }
}
