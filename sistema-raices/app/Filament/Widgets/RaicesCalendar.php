<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use Filament\Actions\Action;
use Filament\Support\Colors\Color;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Saade\FilamentFullCalendar\Data\FetchInfo;
use Saade\FilamentFullCalendar\Widgets\FullCalendarWidget;

class RaicesCalendar extends FullCalendarWidget
{
    protected ?string $heading = 'Agenda de reservas';

    protected ?string $description = 'Cada fecha muestra el cliente, evento, horario y estado de la reserva.';

    public function getDescriptionHtml(): ?Htmlable
    {
        $statuses = [
            ['label' => 'Separada', 'color' => '#b45309'],
            ['label' => 'Confirmada', 'color' => '#047857'],
            ['label' => 'Cancelada', 'color' => '#be123c'],
        ];

        $items = collect($statuses)->map(fn (array $status): string => '<span class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold text-white shadow-sm" style="background-color: '.$status['color'].'">'
            .e($status['label'])
            .'</span>'
        )->implode('');

        return new HtmlString('<div class="flex flex-wrap items-center gap-2 pb-3"><span class="mr-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Estados</span>'.$items.'</div>');
    }

    public function fetchEvents(FetchInfo $info): array
    {
        return Event::query()
            ->with(['client', 'eventType', 'venueConfiguration'])
            ->whereNull('deleted_at')
            ->where('status', '!=', 'released')
            ->whereBetween('event_date', [$info->start->toDateString(), $info->end->subDay()->toDateString()])
            ->orderBy('start_time')
            ->get()
            ->map(function (Event $event): array {
                $status = match ($event->status) {
                    'pending_advance' => 'Separada',
                    'reserved', 'in_preparation', 'completed' => 'Confirmada',
                    'cancelled' => 'Cancelada',
                    default => 'Separada',
                };
                $start = $event->event_date->toDateString().($event->start_time ? 'T'.substr((string) $event->start_time, 0, 8) : '');
                $end = $event->end_time
                    ? $event->event_date->toDateString().'T'.substr((string) $event->end_time, 0, 8)
                    : null;

                return [
                    'id' => $event->getKey(),
                    'title' => trim(($event->client?->full_name ?? 'Cliente').' · '.($event->eventType?->name ?? 'Evento')),
                    'start' => $start,
                    'end' => $end,
                    'allDay' => ! $event->start_time,
                    'url' => EventResource::getUrl('index', [
                        'tableAction' => 'edit',
                        'tableActionRecord' => $event->getKey(),
                    ]),
                    'color' => Color::hex(match ($event->status) {
                        'pending_advance' => '#b45309',
                        'reserved', 'in_preparation', 'completed' => '#047857',
                        'cancelled' => '#be123c',
                        default => '#b45309',
                    }),
                    'extendedProps' => [
                        'client' => $event->client?->full_name ?? 'Cliente sin nombre',
                        'eventType' => $event->eventType?->name ?? 'Evento sin tipo',
                        'venue' => $event->venueConfiguration?->name,
                        'attendees' => $event->adult_count + $event->child_count,
                        'status' => $status,
                    ],
                ];
            })
            ->all();
    }

    public function config(): array
    {
        return [
            'locale' => 'es',
            'firstDay' => 1,
            'initialView' => 'dayGridMonth',
            'height' => 'auto',
            'dayMaxEventRows' => false,
            'dayMaxEvents' => false,
            'eventDisplay' => 'block',
            'headerToolbar' => false,
        ];
    }

    public function eventContent(): string
    {
        return <<<'JS'
            function ({ event, timeText }) {
                const details = event.extendedProps;
                const card = document.createElement('div');
                card.className = 'raices-calendar-event';
                const palette = details.status === 'Cancelada'
                    ? { accent: '#be123c', soft: '#fff1f2' }
                    : details.status === 'Confirmada'
                        ? { accent: '#047857', soft: '#ecfdf5' }
                        : { accent: '#b45309', soft: '#fffbeb' };
                card.style.setProperty('--raices-event-accent', palette.accent);
                card.style.setProperty('--raices-event-soft', palette.soft);

                const time = document.createElement('div');
                time.className = 'raices-calendar-event__time';
                time.textContent = timeText || 'Horario por definir';

                const client = document.createElement('div');
                client.className = 'raices-calendar-event__client';
                client.textContent = details.client || 'Cliente';

                const type = document.createElement('div');
                type.className = 'raices-calendar-event__type';
                type.textContent = details.eventType || 'Evento';

                const meta = document.createElement('div');
                meta.className = 'raices-calendar-event__meta';
                const attendance = Number(details.attendees || 0);
                meta.textContent = `${attendance} asistentes${details.venue ? ` · ${details.venue}` : ''}`;

                const status = document.createElement('span');
                status.className = 'raices-calendar-event__status';
                status.textContent = details.status || '';

                card.append(time, client, type, meta, status);

                return { domNodes: [card] };
            }
        JS;
    }

    protected function toolbarButtons(): array
    {
        return [
            'start' => [['prev', 'next'], 'today'],
            'center' => ['title'],
            'end' => [['dayGridMonth', 'timeGridWeek', 'listWeek'], 'reservations'],
        ];
    }

    protected function toolbarActions(): array
    {
        return [
            Action::make('reservations')
                ->label('Ver reservas')
                ->icon('heroicon-o-list-bullet')
                ->url(EventResource::getUrl('index')),
        ];
    }
}
