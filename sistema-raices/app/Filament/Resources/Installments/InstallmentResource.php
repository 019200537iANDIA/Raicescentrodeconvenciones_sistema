<?php

namespace App\Filament\Resources\Installments;

use App\Filament\Resources\Installments\Pages\ManageInstallments;
use App\Models\Event;
use App\Models\Installment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InstallmentResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $model = Installment::class;

    protected static ?string $modelLabel = 'cuota';

    protected static ?string $pluralModelLabel = 'cuotas y vencimientos';

    protected static ?string $navigationLabel = 'Cuotas';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('event_id')->label('Reserva')->relationship('event', 'id')
                ->getOptionLabelFromRecordUsing(fn (Event $record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Evento').' · '.$record->event_date?->format('d/m/Y'))
                ->searchable()->preload()->required(),
            DatePicker::make('due_date')->label('Vence el')->native(false)->required(),
            TextInput::make('amount')->label('Importe')->numeric()->minValue(0.01)->required(),
            Select::make('status')->label('Estado')->options([
                'pendiente' => 'Pendiente', 'parcial' => 'Parcial', 'pagada' => 'Pagada', 'renegociada' => 'Renegociada', 'cancelada' => 'Cancelada',
            ])->default('pendiente')->required(),
            Textarea::make('notes')->label('Detalle de la cuota')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('due_date')->label('Vencimiento')->date('d/m/Y')->sortable(),
            TextColumn::make('event.client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('event.event_date')->label('Evento')->date('d/m/Y'),
            TextColumn::make('amount')->label('Importe')->money('PEN'),
            TextColumn::make('status')->label('Estado')->badge(),
            TextColumn::make('notes')->label('Detalle')->limit(60),
        ])->filters([
            SelectFilter::make('status')->label('Estado')->options([
                'pendiente' => 'Pendiente', 'parcial' => 'Parcial', 'pagada' => 'Pagada', 'renegociada' => 'Renegociada', 'cancelada' => 'Cancelada',
            ]),
        ])->recordActions([
            EditAction::make()->label('Editar cuota'),
            DeleteAction::make()->label('Eliminar cuota'),
        ])->defaultSort('due_date');
    }

    public static function getPages(): array
    {
        return ['index' => ManageInstallments::route('/')];
    }
}
