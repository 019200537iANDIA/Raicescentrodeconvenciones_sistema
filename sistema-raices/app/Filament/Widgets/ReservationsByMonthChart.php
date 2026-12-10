<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Leandrocfe\FilamentApexCharts\Widgets\ApexChartWidget;

class ReservationsByMonthChart extends ApexChartWidget
{
    protected static ?string $chartId = 'reservationsByMonthChart';

    protected static ?string $heading = 'Reservas por mes';

    protected function getOptions(): array
    {
        $months = collect(range(5, 0))
            ->map(fn (int $offset): Carbon => now()->startOfMonth()->subMonths($offset));

        return [
            'chart' => ['type' => 'bar', 'height' => 300, 'toolbar' => ['show' => false]],
            'series' => [[
                'name' => 'Reservas',
                'data' => $months->map(fn (Carbon $month): int => DB::table('events')
                    ->whereBetween('event_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                    ->whereIn('status', ['pending_advance', 'reserved', 'in_preparation'])
                    ->count())->all(),
            ]],
            'xaxis' => [
                'categories' => $months->map(fn (Carbon $month): string => ucfirst($month->locale('es')->translatedFormat('M y')))->all(),
            ],
            'plotOptions' => ['bar' => ['borderRadius' => 6, 'columnWidth' => '48%']],
            'colors' => ['#0f766e'],
            'dataLabels' => ['enabled' => false],
            'noData' => ['text' => 'Aún no hay reservas'],
        ];
    }
}
