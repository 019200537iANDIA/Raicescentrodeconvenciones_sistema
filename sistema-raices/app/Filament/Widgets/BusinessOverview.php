<?php

namespace App\Filament\Widgets;

use AmjadIqbal\FilamentStatCards\Stat;
use App\Models\Event;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\Quote;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Illuminate\Support\Number;

class BusinessOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Eventos próximos', Event::query()
                ->whereDate('event_date', '>=', today())
                ->whereIn('status', ['pending_advance', 'reserved', 'in_preparation'])
                ->count())
                ->description('Con fecha desde hoy')
                ->descriptionIcon(Heroicon::CalendarDays)
                ->icon('heroicon-o-calendar-days')
                ->iconBackgroundColor('primary')
                ->badge('Agenda', 'primary')
                ->color('primary'),
            Stat::make('Consultas activas', Inquiry::query()
                ->whereIn('status', ['nueva', 'en_atencion'])
                ->count())
                ->description('Nuevas o en atención')
                ->descriptionIcon(Heroicon::ChatBubbleLeftRight)
                ->icon('heroicon-o-chat-bubble-left-right')
                ->iconBackgroundColor('info')
                ->badge('Atención', 'info')
                ->color('info'),
            Stat::make('Cotizaciones enviadas', Quote::query()->where('quote_status', 'enviada')->count())
                ->description('Pendientes de respuesta')
                ->descriptionIcon(Heroicon::DocumentText)
                ->icon('heroicon-o-document-text')
                ->iconBackgroundColor('warning')
                ->badge('Comercial', 'warning')
                ->color('warning'),
            Stat::make('Adelantos este mes', Number::currency(
                (float) Payment::query()
                    ->where('status', 'registrado')
                    ->where('payment_type', 'adelanto')
                    ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->sum('amount'),
                'PEN',
                'es_PE',
            ))
                ->description('Adelantos registrados')
                ->descriptionIcon(Heroicon::Banknotes)
                ->icon('heroicon-o-banknotes')
                ->iconBackgroundColor('success')
                ->badge('Este mes', 'success')
                ->color('success'),
        ];
    }
}
