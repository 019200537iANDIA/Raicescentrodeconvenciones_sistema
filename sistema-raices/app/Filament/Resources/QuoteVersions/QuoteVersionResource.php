<?php

namespace App\Filament\Resources\QuoteVersions;

use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Filament\Resources\QuoteVersions\Pages\EditQuoteVersion;
use App\Filament\Resources\QuoteVersions\Pages\ListQuoteVersions;
use App\Models\Package;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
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
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class QuoteVersionResource extends Resource
{
    protected static ?string $model = QuoteVersion::class;

    protected static ?string $modelLabel = 'detalle de cotización';

    protected static ?string $pluralModelLabel = 'detalles de cotizaciones';

    protected static ?string $navigationLabel = 'Conceptos y versiones';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Cotizaciones y tarifas';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('quote_id')->label('Cotización de origen')->relationship('quote', 'quote_number')
                ->getOptionLabelFromRecordUsing(fn (Quote $record): string => ($record->client?->full_name ?? $record->inquiry?->client?->full_name ?? 'Cliente sin nombre').' · '.($record->eventType?->name ?? 'Evento sin definir').' · '.$record->event_date?->format('d/m/Y').' · '.$record->quote_number)
                ->searchable()->preload()->required(fn (string $operation): bool => $operation === 'create')
                ->live()->afterStateUpdated(fn (Set $set) => $set('selected_service_groups', []))
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('package_id')->label('Paquete')->options(fn (): array => Package::query()
                ->where('is_active', true)->orderBy('id')->pluck('description', 'id')->all())
                ->searchable()->required(fn (string $operation): bool => $operation === 'create')
                ->live()->afterStateUpdated(fn (Set $set) => $set('selected_service_groups', []))
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('currency_code')->label('Moneda')->length(3)->default('PEN')
                ->required()->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('advance_percent')->label('Adelanto (%)')->numeric()->minValue(10)->maxValue(30)->default(20)->required()
                ->helperText('Rango acordado: entre 10% y 30%.')
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('promotion_percent')->label('Promoción lunes a jueves (%)')->numeric()->minValue(20)->maxValue(30)
                ->helperText('Opcional. Se calcula sobre el total y solo aplica a eventos de lunes a jueves.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            Textarea::make('reason')->label('Motivo de esta versión o cambio')->rows(2)->columnSpanFull()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('adjustment_type')->label('Tipo de ajuste autorizado')
                ->options(['descuento' => 'Descuento', 'recargo' => 'Recargo', 'correccion' => 'Corrección'])
                ->placeholder('Sin ajuste')->live()->visible(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('adjustment_amount')->label('Importe del ajuste')->numeric()->default(0)
                ->helperText('Importe positivo. Una corrección también puede ser negativa.')
                ->visible(fn (string $operation): bool => $operation === 'create'),
            Textarea::make('adjustment_reason')->label('Motivo y autorización del ajuste')->rows(2)->columnSpanFull()
                ->visible(fn (string $operation): bool => $operation === 'create'),
            Group::make()->schema(fn (Get $get): array => self::optionalServiceFields($get))
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Repeater::make('lines')->label('Conceptos y servicios cotizados')->relationship('lines')
                ->schema([
                    Select::make('service_id')->label('Servicio del catálogo')->relationship('service', 'name')->searchable()->preload(),
                    TextInput::make('description_snapshot')->label('Descripción para esta cotización')->required()->maxLength(500),
                    TextInput::make('quantity')->label('Cantidad')->numeric()->minValue(0.01)->default(1)->required(),
                    TextInput::make('internal_unit_price')->label('Precio unitario interno')->numeric()->minValue(0)->required(),
                    TextInput::make('line_discount')->label('Descuento en este concepto')->numeric()->minValue(0)->default(0),
                    Toggle::make('display_quantity_to_customer')->label('Mostrar cantidad al cliente')->default(true),
                ])->columns(3)->columnSpanFull()->addActionLabel('Agregar concepto')
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->visible(fn (string $operation): bool => $operation === 'edit'),
        ])->columns(2);
    }

    /** @return array<int, Section|Placeholder> */
    private static function optionalServiceFields(Get $get): array
    {
        $quote = filled($get('quote_id'))
            ? Quote::query()->with('eventType')->find((int) $get('quote_id'))
            : null;

        if (! $quote || ! filled($get('package_id'))) {
            return [Placeholder::make('version_service_help')->label('Opcionales')
                ->content('Selecciona la cotización y el paquete para ver los productos y servicios opcionales por categoría.')];
        }

        $groups = app(CreateQuoteVersionFromCatalog::class)->optionalServiceOptionGroups(
            filled($get('package_id')) ? (int) $get('package_id') : null,
            $quote?->event_type_id,
            $quote?->event_date?->toDateString(),
        );

        $addOnFields = [];
        $menuFields = [];
        $singleChoiceMenus = ['Entrada', 'Plato de fondo'];
        $menuCategories = [...$singleChoiceMenus, 'Postre', 'Bebida caliente/fría', 'Bebidas por persona', 'Bebidas adultos', 'Bocaditos infantiles', 'Bebidas infantiles'];

        foreach ($groups as $category => $options) {
            $fieldName = 'selected_service_groups.'.Str::slug($category, '_');
            $field = in_array($category, $singleChoiceMenus, true)
                ? Select::make($fieldName)->label($category.' · Opcional (elige como máximo uno)')
                    ->options($options)->searchable()->placeholder('No agregar')->live()
                : CheckboxList::make($fieldName)->label($category.' · Opcional')
                    ->options($options)->columns(2)->searchable()->live()
                    ->helperText('Marca solo los productos o servicios que deseas agregar a esta versión.');

            if (in_array($category, $menuCategories, true)) {
                $menuFields[] = $field;
            } else {
                $addOnFields[] = $field;
            }
        }

        $sections = [];
        if ($addOnFields !== []) {
            $sections[] = Section::make('Opcionales del paquete')->schema($addOnFields)->columnSpanFull();
        }
        if ($menuFields !== []) {
            $sections[] = Section::make('Menú de alimentación')->schema($menuFields)->columnSpanFull();
        }

        return $sections ?: [Placeholder::make('version_service_help')->label('Opcionales')
            ->content('Este paquete no tiene servicios opcionales vigentes para el tipo de evento y fecha seleccionados.')];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('quote.quote_number')->label('Cotización')->searchable()->sortable(),
            TextColumn::make('version_number')->label('Versión'),
            TextColumn::make('package.name')->label('Paquete')->placeholder('Personalizado'),
            TextColumn::make('total')->label('Total')->money(fn (QuoteVersion $record): string => $record->currency_code),
            TextColumn::make('advance_percent')->label('Adelanto %')->suffix('%'),
            TextColumn::make('advance_amount')->label('Adelanto')->money(fn (QuoteVersion $record): string => $record->currency_code),
            TextColumn::make('valid_until')->label('Vence')->dateTime('d/m/Y H:i')->sortable(),
            IconColumn::make('is_current')->label('Vigente')->boolean(),
        ])->recordActions([
            EditAction::make()->label('Ver versión'),
            Action::make('customer_pdf')->label('Imprimir cliente')
                ->url(fn (QuoteVersion $record): string => route('quotes.versions.print', [
                    'quote' => $record->quote_id,
                    'version' => $record->id,
                    'audience' => 'customer',
                ]))->openUrlInNewTab(),
            Action::make('manager_pdf')->label('Imprimir gerencia')
                ->url(fn (QuoteVersion $record): string => route('quotes.versions.print', [
                    'quote' => $record->quote_id,
                    'version' => $record->id,
                    'audience' => 'internal',
                ]))->openUrlInNewTab(),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuoteVersions::route('/'),
            'edit' => EditQuoteVersion::route('/{record}/edit'),
        ];
    }
}
