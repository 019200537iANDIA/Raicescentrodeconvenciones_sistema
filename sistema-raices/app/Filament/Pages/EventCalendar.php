<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\RaicesCalendar;
use Filament\Pages\Page;

class EventCalendar extends Page
{
    protected static ?string $navigationLabel = 'Calendario';

    protected static ?string $title = 'Calendario de eventos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 2;

    protected function getHeaderWidgets(): array
    {
        return [RaicesCalendar::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
