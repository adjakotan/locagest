<?php

namespace App\Notifications;

use App\Models\Expense;

/** F93 / R11 : une dépense attend la validation du propriétaire. */
class ExpensePendingApproval extends LocaGestNotification
{
    public function __construct(public Expense $expense) {}

    protected function title(): string
    {
        return 'Dépense à valider — '.self::money($this->expense->amount);
    }

    protected function body(): string
    {
        $e = $this->expense->loadMissing(['recorder', 'property', 'category']);

        return $e->recorder->name.' a saisi une dépense de '.self::money($e->amount).' ('.$e->category->name.') sur '.$e->property->name
            .'. Elle dépasse votre seuil de validation et reste en attente.';
    }

    protected function path(): string
    {
        return '/owner/expenses?status=pending';
    }

    protected function actionLabel(): string
    {
        return 'Valider ou refuser';
    }

    protected function level(): string
    {
        return 'warning';
    }
}
