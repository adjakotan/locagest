<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** F91 : récapitulatif hebdomadaire des retards envoyé au propriétaire. */
class LateSummary extends LocaGestNotification
{
    /** @param list<array{tenant: string, unit: string, property: string, remaining: int, days: int}> $rows */
    public function __construct(public array $rows) {}

    protected function title(): string
    {
        return 'Récapitulatif des retards : '.count($this->rows).' facture(s)';
    }

    protected function body(): string
    {
        return count($this->rows).' facture(s) en retard pour un total de '.self::money(array_sum(array_column($this->rows, 'remaining'))).'.';
    }

    protected function path(): string
    {
        return '/owner/invoices?status=late';
    }

    protected function level(): string
    {
        return 'danger';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = parent::toMail($notifiable);
        foreach (array_slice($this->rows, 0, 30) as $r) {
            $mail->line('• '.$r['tenant'].' — '.$r['property'].' / '.$r['unit'].' : '.self::money($r['remaining']).' ('.$r['days'].' j de retard)');
        }

        return $mail;
    }
}
