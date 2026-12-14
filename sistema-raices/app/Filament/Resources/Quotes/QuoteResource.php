<?php

namespace App\Filament\Resources\Quotes;

use App\Actions\Quotes\ConvertQuoteToEvent;
use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Models\Client;
use App\Models\Package;
use App\Models\Quote;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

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
            Select::make('client_id')->label('Cliente')->relationship('client', 'full_name')
                ->getOptionLabelFromRecordUsing(fn (Client $record): string => $record->full_name.' · '.$record->mobile)
                ->searchable(['full_name', 'mobile'])->preload()->required()
                ->helperText('Selecciona un cliente registrado. El evento y su fecha se ingresan en esta cotización.'),
            Select::make('event_type_id')->label('Tipo de evento')->relationship('eventType', 'name')->searchable()->preload()->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    $set('catalog_items', []);
                    self::resetAttendeeCounts(filled($state) ? (int) $state : null, $set);
                }),
            DatePicker::make('event_date')->label('Fecha del evento')->native(false)->required()->live()
                ->helperText('La cotización tendrá una vigencia de 15 días calendario desde su emisión.'),
            Select::make('venue_configuration_id')->label('Configuración del local (opcional)')
                ->relationship('venueConfiguration', 'name')->searchable()->preload()
                ->placeholder('Selecciona una configuración')
                ->helperText('Opciones basadas en los requerimientos: área verde con salón completo, medio salón o mezanine, y área verde sola.'),
            TextInput::make('total_attendees')->label('Personas')->integer()->minValue(1)->maxValue(65535)->required()->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshCatalogQuantities($get, $set))
                ->readOnly(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->helperText(fn (Get $get): ?string => self::usesAdultChildDistribution($get('event_type_id'))
                    ? 'El total se calcula sumando los adultos y niños que ingreses.'
                    : null),
            TextInput::make('adult_count')->label('Adultos')->integer()->minValue(0)->maxValue(65535)
                ->required(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->visible(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                    $set('total_attendees', (int) $state + (int) $get('child_count'));
                    self::refreshCatalogQuantities($get, $set);
                }),
            TextInput::make('child_count')->label('Niños')->integer()->minValue(0)->maxValue(65535)
                ->required(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))
                ->visible(fn (Get $get): bool => self::usesAdultChildDistribution($get('event_type_id')))->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                    $set('total_attendees', (int) $get('adult_count') + (int) $state);
                    self::refreshCatalogQuantities($get, $set);
                }),
            Placeholder::make('package_price_comparison')->label('Precios aproximados por paquete')
                ->content(fn (Get $get): HtmlString|string => self::packageComparisonHtml($get))
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Select::make('package_id')->label('Paquete')->options(fn (Get $get): array => self::packageOptionsWithEstimate($get))
                ->searchable()->required(fn (string $operation): bool => $operation === 'create')
                ->live()->visible(fn (string $operation): bool => $operation === 'create')
                ->afterStateUpdated(fn (Set $set) => $set('catalog_items', [])),
            TextInput::make('advance_percent')->label('Adelanto (%)')->numeric()->minValue(10)->maxValue(30)->default(20)->live()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->helperText('Rango acordado: entre 10% y 30%.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('promotion_percent')->label('Promoción lunes a jueves (%)')->numeric()->minValue(20)->maxValue(30)->live()
                ->helperText('Opcional. Se calcula sobre el total de la cotización y solo aplica a eventos de lunes a jueves.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            Placeholder::make('quote_price_preview')->label('Previsualización de la cotización')
                ->content(function (Get $get): HtmlString|string {
                    $preview = app(CreateQuoteVersionFromCatalog::class)->quotePreview(
                        filled($get('package_id')) ? (int) $get('package_id') : null,
                        filled($get('event_type_id')) ? (int) $get('event_type_id') : null,
                        filled($get('event_date')) ? (string) $get('event_date') : null,
                        (int) ($get('total_attendees') ?? 0),
                        (int) ($get('adult_count') ?? 0),
                        (int) ($get('child_count') ?? 0),
                        [],
                        filled($get('promotion_percent')) ? (float) $get('promotion_percent') : null,
                        (float) ($get('advance_percent') ?? 20),
                        (array) ($get('catalog_items') ?? []),
                    );

                    if ($preview['lines'] === []) {
                        return 'Selecciona el tipo de evento y el paquete para ver todos los servicios del generador.';
                    }

                    $renderLines = function ($lines, string $heading): string {
                        if ($lines->isEmpty()) {
                            return '';
                        }

                        $rows = $lines->groupBy('category')->map(function ($categoryLines, string $category): string {
                            $items = $categoryLines->map(function (array $line): string {
                                $status = $line['included'] ? '✓ Incluido automáticamente' : ($line['selected'] ? '✓ Agregado' : 'Opcional');
                                $quantity = $line['quantity'] === null ? 'Ingresa asistentes' : number_format($line['quantity'], 2);
                                $unitPrice = $line['unit_price'] === null ? 'Tarifa no registrada' : 'S/ '.number_format($line['unit_price'], 2);
                                $total = $line['total'] === null ? '—' : 'S/ '.number_format($line['total'], 2);

                                return '<tr><td class="px-2 py-1">'.e($line['name']).'<div class="text-xs text-gray-500">'.e($status).'</div></td><td class="px-2 py-1 text-right">'.$quantity.'</td><td class="px-2 py-1 text-right">'.$unitPrice.'</td><td class="px-2 py-1 text-right">'.$total.'</td></tr>';
                            })->implode('');

                            return '<tr><th colspan="4" class="border-b px-2 pt-3 pb-1 text-left font-semibold">'.e($category).'</th></tr>'.$items;
                        })->implode('');

                        return '<section class="mb-4"><h4 class="mb-1 font-semibold">'.e($heading).'</h4><table class="w-full text-sm"><thead><tr><th class="px-2 py-1 text-left">Producto o servicio</th><th class="px-2 py-1 text-right">Cantidad</th><th class="px-2 py-1 text-right">Precio unitario</th><th class="px-2 py-1 text-right">Importe</th></tr></thead><tbody>'.$rows.'</tbody></table></section>';
                    };
                    $includedRows = collect($preview['lines'])->where('included', true);
                    $optionalRows = collect($preview['lines'])->where('included', false);
                    $optionalServiceRows = $optionalRows->filter(fn (array $line): bool => blank($line['selection_group']));
                    $menuRows = $optionalRows->reject(fn (array $line): bool => blank($line['selection_group']));
                    $rows = $renderLines($includedRows, 'Incluidos automáticamente por el paquete');
                    $rows .= $renderLines($optionalServiceRows, 'Opcionales del paquete · solo se suman al seleccionarlos');
                    $rows .= $renderLines($menuRows, 'Opciones del menú · solo se suman al seleccionarlas');
                    $missing = $preview['missing_rates'] === [] ? '' : '<p class="mt-2 text-danger-600">Falta registrar tarifa para: '.e(implode(', ', $preview['missing_rates'])).'.</p>';

                    if (! $preview['pricing_ready']) {
                        $nextStep = $preview['missing_rates'] !== []
                            ? 'Registra una tarifa vigente para cada concepto incluido o seleccionado antes de calcular el total.'
                            : 'Ingresa la fecha y la cantidad de asistentes para calcular el total, el precio por persona y el adelanto.';

                        return new HtmlString('<div class="space-y-2 overflow-x-auto">'.$rows.$missing.'<p class="border-t pt-2 text-right">'.$nextStep.'</p></div>');
                    }

                    $discount = $preview['discount'] > 0 ? '<p>Descuento: − S/ '.number_format($preview['discount'], 2).'</p>' : '';
                    $perPerson = $preview['per_child'] !== null
                        ? '<p>Precio por adulto: S/ '.number_format((float) $preview['per_adult'], 2).' · Precio por niño: S/ '.number_format((float) $preview['per_child'], 2).'</p>'
                        : '<p>Precio por persona: S/ '.number_format((float) $preview['per_adult'], 2).'</p>';

                    return new HtmlString('<div class="space-y-2 overflow-x-auto">'.$rows.$missing.'<div class="border-t pt-2 text-right"><p>Subtotal: S/ '.number_format((float) $preview['subtotal'], 2).'</p>'.$discount.'<p class="font-bold">Total: S/ '.number_format((float) $preview['total'], 2).'</p>'.$perPerson.'<p>Adelanto ('.number_format((float) ($get('advance_percent') ?? 20), 2).' %): S/ '.number_format((float) $preview['advance'], 2).'</p></div></div>');
                })
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Group::make()->schema(fn (Get $get): array => self::packageServiceFields($get))
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Select::make('quote_status')->label('Estado')->options([
                'enviada' => 'Enviada', 'aceptada' => 'Aceptada',
                'rechazada' => 'Rechazada', 'vencida' => 'Vencida', 'convertida' => 'Convertida en reserva', 'cancelada' => 'Cancelada',
            ])->default('enviada')->required()->visible(fn (string $operation): bool => $operation !== 'create'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('quote_number')->label('N.º')->searchable()->sortable(),
            TextColumn::make('client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('eventType.name')->label('Evento')->placeholder('Sin definir'),
            TextColumn::make('event_date')->label('Fecha del evento')->date('d/m/Y')->sortable(),
            TextColumn::make('total_attendees')->label('Asistentes'),
            TextColumn::make('quote_status')->label('Estado')->badge(),
            TextColumn::make('created_at')->label('Elaborada')->dateTime('d/m/Y H:i')->sortable(),
        ])->filters([
            SelectFilter::make('quote_status')->label('Estado')->options([
                'enviada' => 'Enviada', 'aceptada' => 'Aceptada',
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

    /** @return array<int, array{package: Package, preview: array, total_attendees: int}> */
    private static function packageEstimates(Get $get): array
    {
        $eventTypeId = filled($get('event_type_id')) ? (int) $get('event_type_id') : null;

        if (! $eventTypeId) {
            return [];
        }

        $eventDate = filled($get('event_date')) ? (string) $get('event_date') : null;
        $totalAttendees = (int) ($get('total_attendees') ?? 0);
        $adultCount = (int) ($get('adult_count') ?? 0);
        $childCount = (int) ($get('child_count') ?? 0);

        return Package::query()->where('is_active', true)
            ->orderByRaw("CASE name WHEN 'basico' THEN 1 WHEN 'estandar' THEN 2 WHEN 'premium' THEN 3 ELSE 4 END")
            ->get()
            ->map(fn (Package $package): array => [
                'package' => $package,
                'total_attendees' => $totalAttendees,
                'preview' => app(CreateQuoteVersionFromCatalog::class)->quotePreview(
                    (int) $package->id,
                    $eventTypeId,
                    $eventDate,
                    $totalAttendees,
                    $adultCount,
                    $childCount,
                    [],
                    null,
                    (float) ($get('advance_percent') ?? 20),
                ),
            ])->all();
    }

    /** @return array<int, string> */
    private static function packageOptionsWithEstimate(Get $get): array
    {
        return collect(self::packageEstimates($get))->mapWithKeys(function (array $estimate): array {
            $package = $estimate['package'];
            $preview = $estimate['preview'];
            $label = $package->description ?? ucfirst($package->name);

            if ($preview['pricing_ready']) {
                $label .= ' · aprox. S/ '.number_format((float) $preview['total'], 2);
            }

            return [$package->id => $label];
        })->all();
    }

    private static function packageComparisonHtml(Get $get): HtmlString|string
    {
        $estimates = self::packageEstimates($get);

        if ($estimates === []) {
            return 'Selecciona el tipo de evento y registra los asistentes para comparar los paquetes.';
        }

        $cards = collect($estimates)->map(function (array $estimate): string {
            /** @var Package $package */
            $package = $estimate['package'];
            $preview = $estimate['preview'];
            $name = e($package->description ?? ucfirst($package->name));

            if (! $preview['pricing_ready']) {
                $message = $preview['missing_rates'] !== []
                    ? 'Falta tarifa para: '.implode(', ', $preview['missing_rates'])
                    : 'Completa la fecha y asistentes para calcular el aproximado.';

                return '<article class="rounded-lg border p-4"><h3 class="font-semibold">'.$name.'</h3><p class="text-sm">'.e($message).'</p></article>';
            }

            $averagePerPerson = $estimate['total_attendees'] > 0
                ? (float) $preview['total'] / $estimate['total_attendees']
                : 0.0;
            $categories = collect($preview['lines'])->where('included', true)->pluck('category')->unique()->map(fn (string $category): string => e($category))->implode(' · ');

            return '<article class="rounded-lg border p-4"><h3 class="font-semibold">'.$name.'</h3><p class="mt-2 text-xl font-bold">S/ '.number_format((float) $preview['total'], 2).'</p><p class="text-sm">S/ '.number_format(round($averagePerPerson), 0).' por persona, aprox.</p><p class="mt-2 text-xs text-gray-500">Incluye: '.$categories.'</p></article>';
        })->implode('');

        return new HtmlString('<div class="grid gap-3 md:grid-cols-3">'.$cards.'</div><p class="mt-2 text-sm text-gray-500">Estimado con los servicios incluidos del paquete. Opcionales y menú se agregan al seleccionarlos.</p>');
    }

    /** @return array<int, Section|Placeholder> */
    private static function packageServiceFields(Get $get): array
    {
        $packageId = filled($get('package_id')) ? (int) $get('package_id') : null;
        $eventTypeId = filled($get('event_type_id')) ? (int) $get('event_type_id') : null;

        if (! $packageId || ! $eventTypeId) {
            return [Placeholder::make('service_selection_help')->label('Productos y servicios')
                ->content('Selecciona el tipo de evento y el paquete para cargar los servicios incluidos y opcionales del catálogo.')];
        }

        $rows = app(CreateQuoteVersionFromCatalog::class)->packageServiceFormOptions(
            $packageId,
            $eventTypeId,
            filled($get('event_date')) ? (string) $get('event_date') : null,
            (int) ($get('total_attendees') ?? 0),
            (int) ($get('adult_count') ?? 0),
            (int) ($get('child_count') ?? 0),
        );

        if ($rows === []) {
            return [Placeholder::make('service_selection_help')->label('Productos y servicios')
                ->content('No hay servicios vigentes para este paquete y tipo de evento.')];
        }

        $sections = [];
        $includedItems = collect($rows)->filter(fn (array $row): bool => ! $row['item']->is_optional)->values()->all();
        $optionalItems = collect($rows)->filter(fn (array $row): bool => $row['item']->is_optional)->values()->all();
        $optionalServices = array_values(array_filter($optionalItems, fn (array $row): bool => blank($row['item']->service->selection_group)));
        $menuItems = array_values(array_filter($optionalItems, fn (array $row): bool => filled($row['item']->service->selection_group)));

        $includedSections = self::serviceCategorySections($includedItems, $rows);
        if ($includedSections !== []) {
            $sections[] = Section::make('Incluidos automáticamente')->schema($includedSections)->columnSpanFull();
        }
        $optionalSections = self::serviceCategorySections($optionalServices, $rows);
        if ($optionalSections !== []) {
            $sections[] = Section::make('Opcionales del paquete')->schema($optionalSections)->columnSpanFull();
        }
        $menuSections = self::serviceCategorySections($menuItems, $rows);
        if ($menuSections !== []) {
            $sections[] = Section::make('Menú de alimentación')->schema($menuSections)->columnSpanFull();
        }

        return $sections;
    }

    /** @param array<int, array{item: \App\Models\PackageService, rate: mixed, quantity: float, quantity_editable: bool}> $rows @return array<int, Section> */
    private static function serviceCategorySections(array $rows, array $allRows): array
    {
        return collect($rows)->groupBy(fn (array $row): string => $row['item']->service->category)
            ->map(fn ($categoryRows, string $category): Section => Section::make($category)
                ->schema($categoryRows->map(fn (array $row): Group => self::catalogServiceRow($row, $allRows))->all())
                ->columnSpanFull())
            ->values()
            ->all();
    }

    /** @param array{item: \App\Models\PackageService, rate: mixed, quantity: float, quantity_editable: bool} $row */
    private static function catalogServiceRow(array $row, array $allRows): Group
    {
        $item = $row['item'];
        $serviceId = (int) $item->service_id;
        $statePath = 'catalog_items.'.$serviceId;
        $selectionGroup = $item->service->selection_group;
        $singleChoiceMenu = in_array($selectionGroup, ['adult_entry', 'adult_main'], true);
        $isLocked = $item->service->name === 'Alquiler Centro de Convenciones Raíces';
        $fields = [
            Toggle::make($statePath.'.selected')
                ->label($item->service->name)
                ->helperText($item->is_optional ? 'Opcional' : 'Incluido en el paquete')
                ->default(! $item->is_optional)
                ->disabled($isLocked)
                ->live()
                ->afterStateUpdated(function ($state, Set $set) use ($item, $allRows, $singleChoiceMenu): void {
                    if (! $state || ! $singleChoiceMenu) {
                        return;
                    }

                    foreach ($allRows as $otherRow) {
                        $otherItem = $otherRow['item'];

                        if ($otherItem->service->selection_group === $item->service->selection_group
                            && (int) $otherItem->service_id !== (int) $item->service_id) {
                            $set('catalog_items.'.(int) $otherItem->service_id.'.selected', false);
                        }
                    }
                }),
        ];

        if ($row['quantity_editable']) {
            $fields[] = TextInput::make($statePath.'.quantity')->label('Cantidad')->numeric()->minValue(0.01)
                ->default($row['quantity'])->live()
                ->afterStateUpdated(fn (Set $set) => $set($statePath.'.quantity_manual', true));
            $fields[] = Hidden::make($statePath.'.quantity_manual')->default(false);
        }

        $fields[] = TextInput::make($statePath.'.unit_price')->label('Precio unitario')->numeric()->minValue(0)
            ->default($row['rate']?->amount)->live();

        return Group::make($fields)->columns($row['quantity_editable'] ? 3 : 2)->columnSpanFull();
    }

    private static function refreshCatalogQuantities(Get $get, Set $set): void
    {
        $packageId = filled($get('package_id')) ? (int) $get('package_id') : null;
        $eventTypeId = filled($get('event_type_id')) ? (int) $get('event_type_id') : null;

        if (! $packageId || ! $eventTypeId) {
            return;
        }

        $rows = app(CreateQuoteVersionFromCatalog::class)->packageServiceFormOptions(
            $packageId,
            $eventTypeId,
            filled($get('event_date')) ? (string) $get('event_date') : null,
            (int) ($get('total_attendees') ?? 0),
            (int) ($get('adult_count') ?? 0),
            (int) ($get('child_count') ?? 0),
        );

        foreach ($rows as $row) {
            if (! $row['quantity_editable']) {
                continue;
            }

            $serviceId = (int) $row['item']->service_id;
            if (! (bool) $get('catalog_items.'.$serviceId.'.quantity_manual')) {
                $set('catalog_items.'.$serviceId.'.quantity', $row['quantity']);
            }
        }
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
