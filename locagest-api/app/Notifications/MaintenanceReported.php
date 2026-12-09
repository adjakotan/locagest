<?php

namespace App\Notifications;

use App\Models\MaintenanceRequest;

/** F82 : nouveau signalement d'un locataire. */
class MaintenanceReported extends LocaGestNotification
{
    public function __construct(public MaintenanceRequest $request) {}

    protected function title(): string
    {
        return 'Nouveau signalement : '.$this->request->title;
    }

    protected function body(): string
    {
        $r = $this->request->loadMissing(['property', 'unit', 'tenant']);

        return ($r->tenant?->full_name ?? 'Un locataire').' signale un problème'.($r->unit ? ' ('.$r->unit->label.')' : '').' sur '.$r->property->name
            .' — priorité '.mb_strtolower($r->priority->label()).'.';
    }

    protected function path(): string
    {
        return '/owner/maintenance';
    }

    protected function level(): string
    {
        return $this->request->priority->value === 'urgent' ? 'danger' : 'info';
    }
}
