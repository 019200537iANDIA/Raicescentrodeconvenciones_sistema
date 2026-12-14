<?php

namespace App\Filament\Resources\Events;

use App\Actions\Events\CancelEvent;
use App\Filament\Resources\Events\Pages\ManageEvents;
use App\Models\Event;
use App\Models\Quote;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static ?string $modelLabel = 'reserva';

    protected static ?string $pluralModelLabel = 'agenda y reservas';

    protected static ?string $navigationLabel = 'Agenda y reservas';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('client_id')->label('Cliente')->relationship('client', 'full_name')->searchable()->preload()->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('quote_id')->label('Cotización relacionada')->relationship('quote', 'quote_number')->searchable()->preload()
                ->visible(fn (string $operation): bool => $operation === 'edit')
                ->afterStateUpdated(function ($state, Set $set): void {
                    if (! filled($state)) {
                        return;
                    }

                    $quote = Quote::query()->with(['inquiry', 'versions' => fn ($query) => $query->where('is_current', true)])->find((int) $state);

                    if (! $quote) {
                        return;
                    }

                    $set('client_id', $quote->client_id ?? $quote->inquiry?->client_id);
                    $set('event_type_id', $quote->event_type_id);
                    $set('event_date', $quote->event_date?->toDateString());
                    $set('adult_count', $quote->adult_count);
                    $set('child_count', $quote->child_count);
                    $set('quote_version_id', $quote->versions->first()?->id);
                }),
            Select::make('event_type_id')->label('Tipo de evento')->relationship('eventType', 'name')->searchable()->preload()->required(),
            DatePicker::make('event_date')->label('Fecha')->native(false)->required()
                ->unique(table: 'events', column: 'active_event_date', ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->whereNotIn('status', ['cancelled', 'released', 'completed']))
                ->validationMessages(['unique' => 'Ya existe una reserva activa para esa fecha.']),
            TimePicker::make('start_time')->label('Hora de inicio'),
            TimePicker::make('end_time')->label('Hora de fin'),
            Select::make('venue_configuration_id')->label('Configuración del local')->relationship('venueConfiguration', 'name')->searchable()->preload(),
            TextInput::make('adult_count')->label('Adultos')->integer()->minValue(0)->maxValue(65535),
            TextInput::make('child_count')->label('Niños')->integer()->minValue(0)->maxValue(65535),
            TextInput::make('status')->label('Estado')->formatStateUsing(fn (?string $state): string => match ($state) {
                'pending_advance' => 'Separada',
                'reserved', 'in_preparation', 'completed' => 'Confirmada',
                'cancelled' => 'Cancelada',
                'released' => 'Liberada',
                default => $state ?? 'Separada',
            })->disabled()->dehydrated(false),
            Tabs::make('Coordinación del evento')->tabs([
                Tab::make('Proveedores')->schema([
                    Repeater::make('supplierAssignments')->relationship()->label('Pedidos y servicios externos')
                        ->schema([
                            Select::make('supplier_id')->label('Proveedor')->relationship('supplier', 'name')->searchable()->preload()->required(),
                            TextInput::make('item_or_service')->label('Producto o servicio encargado')->required()->maxLength(200),
                            Textarea::make('specification')->label('Especificaciones')->rows(2),
                            TextInput::make('quantity')->label('Cantidad')->numeric()->minValue(0.01),
                            DateTimePicker::make('order_deadline')->label('Límite del pedido')->seconds(false),
                            DateTimePicker::make('delivery_at')->label('Entrega')->seconds(false),
                            TextInput::make('work_schedule')->label('Horario acordado')->maxLength(250),
                            Select::make('status')->label('Estado')->options([
                                'pendiente' => 'Pendiente', 'solicitado' => 'Solicitado', 'confirmado' => 'Confirmado',
                                'entregado' => 'Entregado', 'cancelado' => 'Cancelado',
                            ])->default('pendiente')->required(),
                            Textarea::make('change_notes')->label('Cambios acordados')->rows(2),
                        ])->columns(2)->defaultItems(0)->addActionLabel('Agregar proveedor')->reorderable(false),
                ]),
                Tab::make('Personal')->schema([
                    Repeater::make('staffAssignments')->relationship()->label('Personal asignado al evento')
                        ->schema([
                            Select::make('staff_id')->label('Personal')->relationship('staff', 'full_name')->searchable()->preload()->required(),
                            TextInput::make('event_role')->label('Función en el evento')->required()->maxLength(120),
                            Select::make('status')->label('Estado')->options([
                                'propuesto' => 'Propuesto', 'confirmado' => 'Confirmado', 'reemplazado' => 'Reemplazado',
                                'cancelado' => 'Cancelado', 'completado' => 'Completado',
                            ])->default('propuesto')->required(),
                            Textarea::make('notes')->label('Observaciones o reemplazo acordado')->rows(2)->columnSpanFull(),
                        ])->columns(2)->defaultItems(0)->addActionLabel('Asignar personal')->reorderable(false),
                ]),
            ])->visible(fn (string $operation): bool => $operation === 'edit')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('event_date')->label('Fecha')->date('d/m/Y')->sortable(),
            TextColumn::make('start_time')->label('Hora')->time('H:i')->placeholder('Sin definir'),
            TextColumn::make('client.full_name')->label('Cliente')->searchable()->sortable(),
            TextColumn::make('eventType.name')->label('Evento')->placeholder('Sin definir'),
            TextColumn::make('quoteVersion.total')->label('Cotización')->money(fn (Event $record): string => $record->quoteVersion?->currency_code ?? 'PEN'),
            TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'pending_advance' => 'Separada', 'reserved', 'in_preparation', 'completed' => 'Confirmada',
                'cancelled' => 'Cancelada', 'released' => 'Liberada', default => $state,
            }),
        ])->filters([
            SelectFilter::make('status')->label('Estado')->options([
                'separada' => 'Separada', 'confirmada' => 'Confirmada',
                'cancelada' => 'Cancelada', 'liberada' => 'Fecha disponible',
            ])->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, string $status) => match ($status) {
                'separada' => $query->where('status', 'pending_advance'),
                'confirmada' => $query->whereIn('status', ['reserved', 'in_preparation', 'completed']),
                'cancelada' => $query->where('status', 'cancelled'),
                'liberada' => $query->where('status', 'released'),
                default => $query,
            })),
        ])->recordActions([
            Action::make('cancel')
                ->label('Cancelar evento')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->visible(fn (Event $record): bool => ! in_array($record->status, ['cancelled', 'completed', 'released'], true))
                ->schema([
                    Textarea::make('cancellation_reason')->label('Motivo de cancelación')->required()->rows(3),
                ])
                ->action(fn (Event $record, array $data) => app(CancelEvent::class)->handle($record, $data['cancellation_reason'])),
            EditAction::make()->label('Editar reserva'),
        ])->defaultSort('event_date');
    }

    public static function getPages(): array
    {
        return ['index' => ManageEvents::route('/')];
    }
}
