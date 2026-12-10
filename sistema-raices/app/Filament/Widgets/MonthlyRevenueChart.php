<?php

namespace App\Filament\Widgets;

use App\Models\Payment;
use Illuminate\Support\Carbon;
use Leandrocfe\FilamentApexCharts\Widgets\ApexChartWidget;

class MonthlyRevenueChart extends ApexChartWidget
{
    /**
     * Chart Id
     */
    protected static ?string $chartId = 'monthlyRevenueChart';

    /**
     * Widget Title
     */
    protected static ?string $heading = 'Adelantos de los últimos 6 meses';

    /**
     * Chart options (series, labels, types, size, animations...)
     * https://apexcharts.com/docs/options
     */
    protected function getOptions(): array
    {
        $months = collect(range(5, 0))->map(fn (int $offset): Carbon => now()->startOfMonth()->subMonths($offset));

        return [
            'chart' => [
                'type' => 'area',
                'height' => 300,
            ],
            'series' => [
                [
                    'name' => 'Adelantos (S/)',
                    'data' => $months->map(fn (Carbon $month): float => (float) Payment::query()
                        ->where('status', 'registrado')
                        ->where('payment_type', 'adelanto')
                        ->whereBetween('paid_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
                        ->sum('amount'))->all(),
                ],
            ],
            'xaxis' => [
                'categories' => $months->map(fn (Carbon $month): string => ucfirst($month->locale('es')->translatedFormat('M')))->all(),
                'labels' => [
                    'style' => [
                        'fontFamily' => 'inherit',
                    ],
                ],
            ],
            'yaxis' => [
                'labels' => [
                    'style' => [
                        'fontFamily' => 'inherit',
                    ],
                ],
            ],
            'colors' => ['#0f766e'],
            'stroke' => [
                'curve' => 'smooth',
            ],
            'dataLabels' => [
                'enabled' => false,
            ],
        ];
    }
}
