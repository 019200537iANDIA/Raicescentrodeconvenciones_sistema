<?php

namespace App\Support\Quotes;

class AttendeeRules
{
    private const EVENTS_WITH_ADULT_CHILD_DISTRIBUTION = [
        'Baby Shower',
        'Fiesta Infantil',
        'Graduación colegio inicial/primaria',
        'Reunión familiar',
    ];

    public static function usesAdultChildDistribution(?string $eventTypeName): bool
    {
        return in_array($eventTypeName, self::EVENTS_WITH_ADULT_CHILD_DISTRIBUTION, true);
    }
}
