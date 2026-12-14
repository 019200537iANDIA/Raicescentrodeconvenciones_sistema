<?php

namespace App\Filament\Resources\Services;

use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\Service;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ServiceResource extends Resource
{
    private const CATEGORY_OPTIONS = [
        'LOCAL' => 'Local',
        'DECORACION SALON' => 'Decoración de salón',
        'DECORACION CEREMONIA BODA CIVIL' => 'Decoración de ceremonia / boda civil',
        'MOBILIARIO' => 'Mobiliario',
        'MENAJERIA' => 'Menajería',
        'CRISTALERIA' => 'Cristalería',
        'BEBIDAS' => 'Bebidas',
        'PERSONAL DE SERVICIO' => 'Personal de servicio',
        'EXTRAS DEL PAQUETE' => 'Extras del paquete',
        'OTROS SERVICIOS' => 'Otros servicios',
        'Entrada' => 'Entrada',
        'Plato de fondo' => 'Plato de fondo',
        'Postre' => 'Postre',
        'Bebidas adultos' => 'Bebidas por persona',
        'Bocaditos infantiles' => 'Bocaditos infantiles',
        'Bebidas infantiles' => 'Bebidas infantiles',
    ];

    protected static ?string $model = Service::class;

    protected static ?string $modelLabel = 'servicio';

    protected static ?string $pluralModelLabel = 'servicios';

    protected static ?string $navigationLabel = 'Servicios';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|\UnitEnum|null $navigationGroup = 'Cotizaciones y tarifas';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre del servicio')->required()->maxLength(160),
            Select::make('category')->label('Categoría')->options(self::categoryOptions())
                ->searchable()->required(),
            Select::make('selection_group')->label('Grupo de menú')->options([
                'adult_entry' => 'Entrada para adultos',
                'adult_main' => 'Plato de fondo para adultos',
                'adult_dessert' => 'Postre para adultos',
                'adult_beverage' => 'Bebida para adultos',
                'child_food' => 'Comida para niños',
                'child_beverage' => 'Bebida para niños',
            ])->placeholder('Sin grupo')->helperText('Agrupa alternativas que el generador de cotizaciones debe tratar como una selección.'),
            TextInput::make('unit_label')->label('Unidad de medida')->default('unidad')->required()->maxLength(50),
            Toggle::make('is_active')->label('Disponible')->default(true),
            Textarea::make('description')->label('Descripción')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('category')->label('Categoría')->badge()->searchable(),
            TextColumn::make('name')->label('Servicio')->searchable()->sortable(),
            TextColumn::make('unit_label')->label('Unidad'),
            TextColumn::make('selection_group')->label('Grupo de menú')->placeholder('—')->formatStateUsing(fn (?string $state): ?string => match ($state) {
                'adult_entry' => 'Entrada para adultos',
                'adult_main' => 'Plato de fondo para adultos',
                'adult_dessert' => 'Postre para adultos',
                'adult_beverage' => 'Bebida para adultos',
                'child_food' => 'Comida para niños',
                'child_beverage' => 'Bebida para niños',
                default => $state,
            })->toggleable(),
            IconColumn::make('is_active')->label('Disponible')->boolean(),
        ])->filters([
            SelectFilter::make('category')->label('Categoría')->options(self::categoryOptions()),
        ])->modifyQueryUsing(function (Builder $query): Builder {
            $categoryCases = collect(array_keys(self::CATEGORY_OPTIONS))
                ->map(fn (string $category, int $index): string => "WHEN '".str_replace("'", "''", $category)."' THEN {$index}")
                ->implode(' ');

            return $query->orderByRaw("CASE category {$categoryCases} ELSE 999 END")
                ->orderBy('category')
                ->orderBy('name');
        })->recordActions([
            EditAction::make()->label('Editar'),
            DeleteAction::make()->label('Eliminar'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> */
    private static function categoryOptions(): array
    {
        $options = self::CATEGORY_OPTIONS;

        foreach (Service::query()->whereNotNull('category')->distinct()->pluck('category') as $category) {
            $options[$category] ??= ucfirst(mb_strtolower($category));
        }

        return $options;
    }
}
