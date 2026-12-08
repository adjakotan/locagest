<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** F09 : journal d'activité — qui a saisi, modifié ou annulé quoi, et quand. */
class ActivityLogger
{
    public static function log(?User $by, Property $property, string $action, string $description, ?Model $subject = null): void
    {
        ActivityLog::create([
            'owner_id' => $property->owner_id,
            'user_id' => $by?->id,
            'property_id' => $property->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => mb_substr($description, 0, 255),
        ]);
    }

    public static function money(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
