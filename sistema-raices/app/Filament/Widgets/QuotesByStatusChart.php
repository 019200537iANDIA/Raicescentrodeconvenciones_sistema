<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Facades\DB;
use Leandrocfe\FilamentApexCharts\Widgets\ApexChartWidget;

class QuotesByStatusChart extends ApexChartWidget
{
    protected static ?string $chartId = 'quotesByStatusChart';

    protected static ?string $heading = 'Cotizaciones por estado';

    protected function getOptions(): array
    {
        $labels = [
            'enviada' => 'Enviada',
            'aceptada' => 'Aceptada',
            'rechazada' => 'Rechazada',
            'vencida' => 'Vencida',
            'convertida' => 'Convertida en reserva',
            'cancelada' => 'Cancelada',
        ];

        $counts = DB::table('quotes')
            ->whereNull('deleted_at')
            ->where('quote_status', '!=', 'borrador')
            ->select('quote_status', DB::raw('COUNT(*) as total'))
            ->groupBy('quote_status')
            ->pluck('total', 'quote_status');

        return [
            'chart' => ['type' => 'donut', 'height' => 300],
            'series' => $counts->values()->map(fn ($value): int => (int) $value)->all(),
            'labels' => $counts->keys()->map(fn (string $status): string => $labels[$status] ?? ucfirst($status))->all(),
            'colors' => ['#b45309', '#0369a1', '#047857', '#be123c', '#64748b', '#6d28d9', '#9f1239'],
            'legend' => ['position' => 'bottom'],
            'dataLabels' => ['enabled' => true],
            'noData' => ['text' => 'Aún no hay cotizaciones'],
        ];
    }
}
