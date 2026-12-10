<?php

namespace App\Filament\Resources\Staff;

use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\Staff;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class StaffResource extends Resource
{
    protected static ?string $model = Staff::class;

    protected static ?string $modelLabel = 'personal';

    protected static ?string $pluralModelLabel = 'personal';

    protected static ?string $navigationLabel = 'Personal';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'Coordinación de proveedores y personal';

    protected static ?int $navigationSort = 9;

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('full_name')->label('Nombre completo')->required()->maxLength(160),
                TextInput::make('function_name')->label('Función')->maxLength(120),
                TextInput::make('phone')->label('Celular')->tel()->maxLength(30),
                Toggle::make('is_active')->label('Disponible para asignaciones')->default(true),
            ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')->label('Personal')->searchable()->sortable(),
                TextColumn::make('function_name')->label('Función')->placeholder('—'),
                TextColumn::make('phone')->label('Celular')->placeholder('—'),
                IconColumn::make('is_active')->label('Disponible')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Disponibilidad')->trueLabel('Activos')->falseLabel('Inactivos')])
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Archivar'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStaff::route('/'),
        ];
    }
}
