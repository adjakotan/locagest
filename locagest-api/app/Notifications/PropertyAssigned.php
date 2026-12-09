<?php

namespace App\Notifications;

use App\Models\Property;

/** F06 : un bien est confié à un gestionnaire qui a déjà un compte. */
class PropertyAssigned extends LocaGestNotification
{
    public function __construct(public Property $property) {}

    protected function title(): string
    {
        return 'Nouveau bien à gérer : '.$this->property->name;
    }

    protected function body(): string
    {
        $owner = $this->property->owner;

        return ($owner->company_name ?: $owner->name).' vous confie la gestion du bien '.$this->property->name.' ('.$this->property->city.').';
    }

    protected function path(): string
    {
        return '/owner/properties/'.$this->property->id;
    }
}
