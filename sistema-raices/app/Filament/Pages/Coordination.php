<?php

namespace App\Filament\Pages;

use App\Models\Event;
use Filament\Pages\Page;

class Coordination extends Page
{
    protected string $view = 'filament.pages.coordination';

    protected static ?string $slug = 'coordination';

    protected static ?string $navigationLabel = 'Coordinación';

    protected static ?string $title = 'Coordinación de eventos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Coordinación de proveedores y personal';

    protected static ?int $navigationSort = 1;

    protected function getViewData(): array
    {
        $activeSupplierAssignment = static fn ($query) => $query->where('status', '!=', 'cancelado');
        $activeStaffAssignment = static fn ($query) => $query->whereNotIn('status', ['cancelado', 'reemplazado']);

        $upcomingEvents = Event::query()
            ->whereDate('event_date', '>=', today())
            ->whereIn('status', ['pending_advance', 'reserved', 'in_preparation']);

        return [
            'upcomingCount' => (clone $upcomingEvents)->count(),
            'withoutSuppliersCount' => (clone $upcomingEvents)->whereDoesntHave('supplierAssignments', $activeSupplierAssignment)->count(),
            'withoutStaffCount' => (clone $upcomingEvents)->whereDoesntHave('staffAssignments', $activeStaffAssignment)->count(),
            'events' => (clone $upcomingEvents)
                ->with(['client', 'eventType', 'venueConfiguration'])
                ->withCount([
                    'supplierAssignments' => $activeSupplierAssignment,
                    'staffAssignments' => $activeStaffAssignment,
                ])
                ->orderBy('event_date')
                ->orderBy('start_time')
                ->limit(12)
                ->get(),
        ];
    }
}
