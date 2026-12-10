<?php

namespace App\Actions\Events;

use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelEvent
{
    public function handle(Event $event, string $reason): Event
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['cancellation_reason' => 'Indica el motivo de cancelación.']);
        }

        return DB::transaction(function () use ($event, $reason): Event {
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);

            if (in_array($lockedEvent->status, ['cancelled', 'completed', 'released'], true)) {
                throw ValidationException::withMessages(['event' => 'El evento ya no se puede cancelar en su estado actual.']);
            }

            $lockedEvent->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            $refundableAmount = (float) $lockedEvent->payments()->where('status', 'registrado')->sum('amount')
                - (float) $lockedEvent->refunds()->where('status', 'pagada')->sum('amount');

            if ($refundableAmount > 0) {
                $lockedEvent->refunds()->create([
                    'amount' => $refundableAmount,
                    'reason' => 'Cancelación del evento: '.$reason,
                    'status' => 'solicitada',
                ]);
            }

            return $lockedEvent->refresh();
        });
    }
}
