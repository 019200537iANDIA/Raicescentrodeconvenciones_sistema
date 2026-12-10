<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use App\Models\Supplier;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $modelLabel = 'proveedor';

    protected static ?string $pluralModelLabel = 'proveedores';

    protected static ?string $navigationLabel = 'Proveedores';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|\UnitEnum|null $navigationGroup = 'Coordinación de proveedores y personal';

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Proveedor')->required()->maxLength(160),
                TextInput::make('service_type')->label('Producto o servicio que brinda')->required()->maxLength(120),
                TextInput::make('contact_name')->label('Persona de contacto')->maxLength(160),
                TextInput::make('contact_phone')->label('Celular o teléfono')->tel()->maxLength(30),
                Toggle::make('is_active')->label('Disponible')->default(true),
                Textarea::make('notes')->label('Observaciones')->rows(3)->columnSpanFull(),
            ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Proveedor')->searchable()->sortable(),
                TextColumn::make('service_type')->label('Servicio o producto')->searchable(),
                TextColumn::make('contact_name')->label('Contacto')->placeholder('—'),
                TextColumn::make('contact_phone')->label('Teléfono')->placeholder('—'),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Disponibilidad')->trueLabel('Activos')->falseLabel('Inactivos')])
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Desactivar')->modalHeading('Desactivar proveedor'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSuppliers::route('/'),
        ];
    }
}
