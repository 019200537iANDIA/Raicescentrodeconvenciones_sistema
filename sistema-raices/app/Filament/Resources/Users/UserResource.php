<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $navigationLabel = 'Usuarios y acceso';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static string|\UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(255),
            TextInput::make('email')->label('Correo')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            Select::make('role')->label('Cargo')->options([
                'propietario' => 'Propietario',
                'gerente' => 'Gerente',
            ])->default('gerente')->required()
                ->helperText('La matriz validada asigna los mismos permisos al propietario y a la gerente.'),
            Toggle::make('is_active')->label('Acceso activo')->default(true)
                ->disabled(fn (?User $record): bool => $record?->is(auth()->user()) ?? false),
            TextInput::make('password')->label('Contraseña')->password()->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->minLength(8)->maxLength(255)
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Déjala vacía para conservar la contraseña actual.' : null),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
            TextColumn::make('email')->label('Correo')->searchable(),
            TextColumn::make('role')->label('Cargo')->badge()->formatStateUsing(fn (string $state): string => $state === 'propietario' ? 'Propietario' : 'Gerente'),
            IconColumn::make('is_active')->label('Acceso')->boolean(),
        ])->filters([
            SelectFilter::make('role')->label('Cargo')->options(['propietario' => 'Propietario', 'gerente' => 'Gerente']),
        ])->recordActions([
            EditAction::make()->label('Editar acceso'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
