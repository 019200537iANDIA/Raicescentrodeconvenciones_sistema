<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Facades\DB;
use Leandrocfe\FilamentApexCharts\Widgets\ApexChartWidget;

class ReservationsByEventTypeChart extends ApexChartWidget
{
    protected static ?string $chartId = 'reservationsByEventTypeChart';

    protected static ?string $heading = 'Reservas por tipo de evento';

    protected function getOptions(): array
    {
        $rows = DB::table('events as e')
            ->join('event_types as et', 'et.id', '=', 'e.event_type_id')
            ->whereIn('e.status', ['pending_advance', 'reserved', 'in_preparation'])
            ->select('et.name', DB::raw('COUNT(*) as total'))
            ->groupBy('et.id', 'et.name')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        return [
            'chart' => ['type' => 'bar', 'height' => 300, 'toolbar' => ['show' => false]],
            'series' => [[
                'name' => 'Reservas',
                'data' => $rows->pluck('total')->map(fn ($value): int => (int) $value)->all(),
            ]],
            'xaxis' => [
                'categories' => $rows->pluck('name')->all(),
                'labels' => ['rotate' => -25],
            ],
            'plotOptions' => ['bar' => ['borderRadius' => 5, 'columnWidth' => '52%']],
            'colors' => ['#6d28d9'],
            'dataLabels' => ['enabled' => false],
            'noData' => ['text' => 'Aún no hay reservas por tipo'],
        ];
    }
}
