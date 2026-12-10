<?php

namespace App\Filament\Resources\Quotes;

use App\Actions\Quotes\ConvertQuoteToEvent;
use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Quote;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class QuoteResource extends Resource
{
    protected static ?string $model = Quote::class;

    protected static ?string $modelLabel = 'cotización';

    protected static ?string $pluralModelLabel = 'cotizaciones';

    protected static ?string $navigationLabel = 'Cotizaciones';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'Cotizaciones y tarifas';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('inquiry_id')->label('Consulta de origen')->relationship('inquiry', 'id')
                ->getOptionLabelFromRecordUsing(fn ($record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Evento sin definir').' · '.($record->event_date_requested?->format('d/m/Y') ?? $record->created_at?->format('d/m/Y')))
                ->searchable()->preload()->required()
                ->helperText('Si no hay opciones, registra primero un cliente y una consulta en Comercial → Consultas.')
                ->afterStateUpdated(function ($state, Set $set): void {
                    $inquiry = Inquiry::query()->find($state);

                    if ($inquiry?->event_type_id) {
                        $set('event_type_id', $inquiry->event_type_id);
                        $set('selected_service_ids', []);
                        self::resetAttendeeCounts((int) $inquiry->event_type_id, $set);
                    }

                    if ($inquiry?->event_date_requested) {
                        $set('event_date', $inquiry->event_date_requested->toDateString());
                    }
                }),
            Select::make('event_type_id')->label('Tipo de evento')->relationship('eventType', 'name')->searchable()->preload()->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    $set('selected_service_ids', []);
                    self::resetAttendeeCounts(filled($state) ? (int) $state : null, $set);
                }),
            DatePicker::make('event_date')->label('Fecha del evento')->native(false)->required(),
            Select::make('venue_configuration_id')->label('Configuración del local (opcional)')
                ->relationship('venueConfiguration', 'name')->searchable()->preload()
                ->placeholder('Selecciona una configuración')
                ->helperText('Opciones basadas en los requerimientos: área verde con salón completo, medio salón o mezanine, y área verde sola.'),
            TextInput::make('total_attendees')->label('Personas')->integer()->minValue(1)->maxValue(65535)->required()->live()
                ->readOnly(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->helperText(fn (Get $get): ?string => self::usesAdultChildDistribution($get('event_type_id'))
                    ? 'El total se calcula sumando los adultos y niños que ingreses.'
                    : null),
            TextInput::make('adult_count')->label('Adultos')->integer()->minValue(0)->maxValue(65535)
                ->required(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->visible(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))->live()
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('total_attendees', (int) $state + (int) $get('child_count'))),
            TextInput::make('child_count')->label('Niños')->integer()->minValue(0)->maxValue(65535)
                ->required(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->visible(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))->live()
                ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('total_attendees', (int) $get('adult_count') + (int) $state)),
            Select::make('package_id')->label('Paquete')->options(fn (): array => Package::query()
                ->where('is_active', true)->orderBy('id')->pluck('description', 'id')->all())
                ->searchable()->required(fn (string $operation): bool => $operation === 'create')
                ->live()->visible(fn (string $operation): bool => $operation === 'create')
                ->afterStateUpdated(fn (Set $set) => $set('selected_service_ids', [])),
            TextInput::make('advance_percent')->label('Adelanto (%)')->numeric()->minValue(10)->maxValue(30)->default(20)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->helperText('Rango acordado: entre 10% y 30%.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('promotion_percent')->label('Promoción lunes a jueves (%)')->numeric()->minValue(20)->maxValue(30)
                ->helperText('Opcional. Se calcula sobre el total de la cotización y solo aplica a eventos de lunes a jueves.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            CheckboxList::make('selected_service_ids')->label('Servicios opcionales y menú')
                ->options(fn (Get $get): array => app(CreateQuoteVersionFromCatalog::class)->optionalServiceOptions(
                    filled($get('package_id')) ? (int) $get('package_id') : null,
                    filled($get('event_type_id')) ? (int) $get('event_type_id') : null,
                    filled($get('event_date')) ? (string) $get('event_date') : null,
                ))
                ->columns(2)->searchable()->live()
                ->helperText(fn (Get $get): string => blank($get('package_id')) || blank($get('event_type_id'))
                    ? 'Selecciona el tipo de evento y el paquete para cargar las opciones del catálogo.'
                    : (self::usesAdultChildDistribution($get('event_type_id'))
                        ? 'El sistema agrega los servicios incluidos. Selecciona una entrada y un fondo para adultos; si registras niños, también comida y bebida infantil.'
                        : 'El sistema agrega los servicios incluidos. Selecciona una entrada y un fondo calculados para el total de personas.'))
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Select::make('quote_status')->label('Estado')->options([
                'borrador' => 'Borrador', 'enviada' => 'Enviada', 'aceptada' => 'Aceptada',
                'rechazada' => 'Rechazada', 'vencida' => 'Vencida', 'convertida' => 'Convertida en reserva', 'cancelada' => 'Cancelada',
            ])->default('borrador')->required(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('quote_number')->label('N.º')->searchable()->sortable(),
            TextColumn::make('inquiry.client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('eventType.name')->label('Evento')->placeholder('Sin definir'),
            TextColumn::make('event_date')->label('Fecha del evento')->date('d/m/Y')->sortable(),
            TextColumn::make('total_attendees')->label('Asistentes'),
            TextColumn::make('quote_status')->label('Estado')->badge(),
            TextColumn::make('created_at')->label('Elaborada')->dateTime('d/m/Y H:i')->sortable(),
        ])->filters([
            SelectFilter::make('quote_status')->label('Estado')->options([
                'borrador' => 'Borrador', 'enviada' => 'Enviada', 'aceptada' => 'Aceptada',
                'rechazada' => 'Rechazada', 'vencida' => 'Vencida', 'convertida' => 'Convertida en reserva', 'cancelada' => 'Cancelada',
            ]),
        ])->recordActions([
            Action::make('newVersion')
                ->label('Nueva versión')
                ->icon('heroicon-o-document-duplicate')
                ->visible(fn (Quote $record): bool => $record->versions()->exists())
                ->fillForm(function (Quote $record): array {
                    $source = $record->versions()->with('lines')->orderByDesc('version_number')->first();

                    return [
                        'reason' => '',
                        'adjustment_amount' => 0,
                        'promotion_percent' => null,
                        'lines' => $source?->lines->map(fn ($line): array => [
                            'service_id' => $line->service_id,
                            'description_snapshot' => $line->description_snapshot,
                            'quantity' => $line->quantity,
                            'internal_unit_price' => $line->internal_unit_price,
                            'line_discount' => $line->line_discount,
                            'display_quantity_to_customer' => $line->display_quantity_to_customer,
                            'sort_order' => $line->sort_order,
                        ])->all() ?? [],
                    ];
                })
                ->schema([
                    Textarea::make('reason')->label('Motivo de la nueva versión')->required()->rows(2)->maxLength(500),
                    TextInput::make('promotion_percent')->label('Promoción lunes a jueves (%)')->numeric()->minValue(20)->maxValue(30)
                        ->helperText('Opcional. Se calcula sobre el total y solo aplica a eventos de lunes a jueves.'),
                    Select::make('adjustment_type')->label('Ajuste autorizado')
                        ->options(['descuento' => 'Descuento', 'recargo' => 'Recargo', 'correccion' => 'Corrección'])
                        ->placeholder('Sin ajuste')->live(),
                    TextInput::make('adjustment_amount')->label('Importe del ajuste')->numeric()->default(0)
                        ->helperText('Registra cero si no corresponde un ajuste.'),
                    Textarea::make('adjustment_reason')->label('Motivo y autorización del ajuste')->rows(2)->maxLength(500)
                        ->visible(fn (Get $get): bool => filled($get('adjustment_type'))),
                    Repeater::make('lines')->label('Conceptos conservados de la versión anterior')->schema([
                        Select::make('service_id')->label('Servicio')->options(fn (): array => Service::query()->orderBy('name')->pluck('name', 'id')->all())->searchable(),
                        TextInput::make('description_snapshot')->label('Concepto')->required()->maxLength(500),
                        TextInput::make('quantity')->label('Cantidad')->numeric()->minValue(0.01)->required(),
                        TextInput::make('internal_unit_price')->label('Precio unitario interno')->numeric()->minValue(0)->required(),
                        TextInput::make('line_discount')->label('Descuento')->numeric()->minValue(0)->default(0),
                        Toggle::make('display_quantity_to_customer')->label('Mostrar cantidad al cliente')->default(true),
                    ])->columns(3)->minItems(1)->reorderable()->columnSpanFull(),
                ])
                ->action(fn (Quote $record, array $data) => app(CreateQuoteVersionFromCatalog::class)->duplicateVersion($record, $data))
                ->successNotificationTitle('Nueva versión creada con los conceptos conservados'),
            Action::make('convertToEvent')->label('Crear reserva')
                ->icon('heroicon-o-calendar-days')
                ->color('success')
                ->visible(fn (Quote $record): bool => $record->quote_status === 'aceptada' && ! $record->events()->exists())
                ->form([
                    TextInput::make('hold_days')->label('Días para pagar el adelanto')->integer()->default(15)->minValue(1)->required()
                        ->helperText('La fecha quedará retenida hasta este plazo; al registrar el adelanto pasará a reservada.'),
                ])
                ->action(fn (Quote $record, array $data) => app(ConvertQuoteToEvent::class)->handle($record, (int) $data['hold_days']))
                ->successNotificationTitle('Reserva creada y fecha retenida'),
            EditAction::make()->label('Editar'),
            DeleteAction::make()->label('Eliminar'),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotes::route('/'),
            'create' => CreateQuote::route('/create'),
            'edit' => EditQuote::route('/{record}/edit'),
        ];
    }

    private static function usesAdultChildDistribution(mixed $eventTypeId): bool
    {
        return app(CreateQuoteVersionFromCatalog::class)->requiresAdultChildDistribution(
            filled($eventTypeId) ? (int) $eventTypeId : null,
        );
    }

    private static function resetAttendeeCounts(?int $eventTypeId, Set $set): void
    {
        if (! self::usesAdultChildDistribution($eventTypeId)) {
            $set('adult_count', 0);
            $set('child_count', 0);

            return;
        }

        $set('adult_count', null);
        $set('child_count', null);
    }
}
