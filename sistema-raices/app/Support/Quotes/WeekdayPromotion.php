<?php

namespace App\Support\Quotes;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class WeekdayPromotion
{
    public function validate(?float $percent, ?string $eventDate): void
    {
        if ($percent === null) {
            return;
        }

        $date = $eventDate ? Carbon::parse($eventDate) : null;
        if ($percent < 20 || $percent > 30 || ! $date || $date->dayOfWeek < 1 || $date->dayOfWeek > 4) {
            throw ValidationException::withMessages([
                'data.promotion_percent' => 'La promoción debe ser de 20% a 30% y el evento debe ser de lunes a jueves.',
            ]);
        }
    }

    public function amount(float $quoteTotalBeforePromotion, float $percent): float
    {
        return round(max(0, $quoteTotalBeforePromotion) * $percent / 100, 2);
    }
}
