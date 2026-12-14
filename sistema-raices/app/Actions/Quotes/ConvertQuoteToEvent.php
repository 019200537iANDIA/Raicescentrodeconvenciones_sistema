<?php

namespace App\Actions\Quotes;

use App\Models\Contract;
use App\Models\Event;
use App\Models\Quote;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertQuoteToEvent
{
    public function handle(Quote $quote, int $holdDays = 15): Event
    {
        if ($holdDays < 1) {
            throw ValidationException::withMessages(['holdDays' => 'El plazo de reserva temporal debe ser de al menos un día.']);
        }

        try {
            return DB::transaction(function () use ($quote, $holdDays): Event {
                $lockedQuote = Quote::query()
                    ->with(['client', 'inquiry.client', 'eventType', 'venueConfiguration', 'versions' => fn ($query) => $query->where('is_current', true)])
                    ->lockForUpdate()
                    ->findOrFail($quote->id);
                $version = $lockedQuote->versions->first();

                if ($lockedQuote->quote_status !== 'aceptada' || ! $version) {
                    throw ValidationException::withMessages(['quote' => 'Marca la cotización como aceptada y asegúrate de que tenga una versión vigente antes de reservar.']);
                }

                if ($version->valid_until?->isPast()) {
                    throw ValidationException::withMessages(['quote' => 'La cotización aceptada ya venció. Emite una nueva versión antes de reservar.']);
                }

                if ($lockedQuote->events()->exists()) {
                    throw ValidationException::withMessages(['quote' => 'Esta cotización ya fue convertida en reserva.']);
                }

                if (Event::query()->whereDate('event_date', $lockedQuote->event_date)
                    ->whereNotIn('status', ['cancelled', 'released', 'completed'])->exists()) {
                    throw ValidationException::withMessages(['event_date' => 'Ya existe una reserva activa para esa fecha.']);
                }

                $event = Event::query()->create([
                    'client_id' => $lockedQuote->client_id ?? $lockedQuote->inquiry?->client_id,
                    'quote_id' => $lockedQuote->id,
                    'quote_version_id' => $version->id,
                    'event_type_id' => $lockedQuote->event_type_id,
                    'venue_configuration_id' => $lockedQuote->venue_configuration_id,
                    'event_date' => $lockedQuote->event_date->toDateString(),
                    'adult_count' => $lockedQuote->adult_count,
                    'child_count' => $lockedQuote->child_count,
                    'status' => 'pending_advance',
                    'hold_expires_at' => now()->addDays($holdDays),
                    'created_by' => auth()->id(),
                ]);

                Contract::query()->create([
                    'event_id' => $event->id,
                    'version_number' => 1,
                    'status' => 'borrador',
                    'terms_snapshot' => [
                        'client' => $event->client->full_name,
                        'event_type' => $lockedQuote->eventType?->name,
                        'event_date' => $lockedQuote->event_date->toDateString(),
                        'venue_configuration' => $lockedQuote->venueConfiguration?->name,
                        'package' => $version->package?->name,
                        'attendees' => $lockedQuote->total_attendees,
                        'quote_number' => $lockedQuote->quote_number,
                        'quote_version' => $version->version_number,
                        'advance_percent' => $version->advance_percent,
                        'advance_amount' => $version->advance_amount,
                        'balance_due' => $version->total,
                        'hold_expires_at' => $event->hold_expires_at->toIso8601String(),
                    ],
                    'total_amount' => $version->total,
                    'created_by' => auth()->id(),
                ]);

                $lockedQuote->update(['quote_status' => 'convertida']);
                $lockedQuote->inquiry->update(['status' => 'reservada']);

                return $event->load(['client', 'quoteVersion']);
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'events_one_active_reservation_per_date')
                || str_contains($exception->getMessage(), 'active_event_date')) {
                throw ValidationException::withMessages(['event_date' => 'Otra reserva ocupó esa fecha. Elige otra fecha para este evento.']);
            }

            throw $exception;
        }
    }
}
