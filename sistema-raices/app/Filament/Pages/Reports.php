<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\QuotesByStatusChart;
use App\Filament\Widgets\ReservationsByEventTypeChart;
use App\Filament\Widgets\ReservationsByMonthChart;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Reports extends Page
{
    protected string $view = 'filament.pages.reports';

    protected static ?string $navigationLabel = 'Informes';

    protected static ?string $title = 'Informes';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|\UnitEnum|null $navigationGroup = 'Reportes';

    protected static ?int $navigationSort = 12;

    protected function getHeaderWidgets(): array
    {
        return [
            QuotesByStatusChart::class,
            ReservationsByMonthChart::class,
            ReservationsByEventTypeChart::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2, '2xl' => 3];
    }

    public function downloadReport(string $report): StreamedResponse
    {
        return match ($report) {
            'quotes' => $this->downloadQuotes(),
            'reservations' => $this->downloadReservations(),
            'events' => $this->downloadEvents(),
            default => abort(404),
        };
    }

    private function downloadQuotes(): StreamedResponse
    {
        $query = DB::table('quotes as q')
            ->leftJoin('inquiries as i', 'i.id', '=', 'q.inquiry_id')
            ->leftJoin('clients as c', 'c.id', '=', 'i.client_id')
            ->leftJoin('event_types as et', 'et.id', '=', 'q.event_type_id')
            ->leftJoin('quote_versions as qv', function ($join): void {
                $join->on('qv.quote_id', '=', 'q.id')->where('qv.is_current', true);
            })
            ->whereNull('q.deleted_at')
            ->orderBy('q.event_date')
            ->select(['q.quote_number', 'c.full_name as client', 'et.name as event_type', 'q.event_date', 'q.total_attendees', 'q.quote_status', 'qv.version_number', 'qv.total']);

        return $this->streamCsv('cotizaciones', [
            'N.° cotización', 'Cliente', 'Tipo de evento', 'Fecha del evento', 'Personas', 'Estado', 'Versión vigente', 'Total (PEN)',
        ], function ($stream) use ($query): void {
            $query->chunk(500, function ($rows) use ($stream): void {
                foreach ($rows as $row) {
                    fputcsv($stream, [$row->quote_number, $row->client, $row->event_type, $row->event_date, $row->total_attendees, $row->quote_status, $row->version_number, $row->total], ';', '"', '\\');
                }
            });
        });
    }

    private function downloadReservations(): StreamedResponse
    {
        $query = DB::table('events as e')
            ->join('clients as c', 'c.id', '=', 'e.client_id')
            ->leftJoin('event_types as et', 'et.id', '=', 'e.event_type_id')
            ->leftJoin('quote_versions as qv', 'qv.id', '=', 'e.quote_version_id')
            ->whereIn('e.status', ['pending_advance', 'reserved', 'in_preparation'])
            ->orderBy('e.event_date')
            ->select(['e.event_date', 'e.start_time', 'c.full_name as client', 'et.name as event_type', 'e.status', 'qv.total']);

        return $this->streamCsv('reservas', [
            'Fecha', 'Hora', 'Cliente', 'Tipo de evento', 'Estado', 'Total cotizado (PEN)',
        ], function ($stream) use ($query): void {
            $query->chunk(500, function ($rows) use ($stream): void {
                foreach ($rows as $row) {
                    fputcsv($stream, [$row->event_date, $row->start_time, $row->client, $row->event_type, $this->statusLabel($row->status), $row->total], ';', '"', '\\');
                }
            });
        });
    }

    private function downloadEvents(): StreamedResponse
    {
        $query = DB::table('events as e')
            ->join('clients as c', 'c.id', '=', 'e.client_id')
            ->leftJoin('event_types as et', 'et.id', '=', 'e.event_type_id')
            ->leftJoin('quote_versions as qv', 'qv.id', '=', 'e.quote_version_id')
            ->whereIn('e.status', ['in_preparation', 'completed', 'cancelled', 'released'])
            ->orderBy('e.event_date')
            ->select(['e.event_date', 'e.start_time', 'c.full_name as client', 'et.name as event_type', 'e.status', 'qv.total']);

        return $this->streamCsv('eventos', [
            'Fecha', 'Hora', 'Cliente', 'Tipo de evento', 'Estado', 'Total cotizado (PEN)',
        ], function ($stream) use ($query): void {
            $query->chunk(500, function ($rows) use ($stream): void {
                foreach ($rows as $row) {
                    fputcsv($stream, [$row->event_date, $row->start_time, $row->client, $row->event_type, $this->statusLabel($row->status), $row->total], ';', '"', '\\');
                }
            });
        });
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending_advance' => 'Separada',
            'reserved', 'in_preparation', 'completed' => 'Confirmada',
            'cancelled' => 'Cancelada',
            'released' => 'Fecha disponible',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /** @param array<int, string> $headers */
    private function streamCsv(string $name, array $headers, callable $writeRows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $writeRows): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ';', '"', '\\');
            $writeRows($stream);
            fclose($stream);
        }, $name.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
