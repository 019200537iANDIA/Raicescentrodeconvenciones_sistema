<?php

namespace App\Filament\Resources\Interactions;

use App\Filament\Resources\Interactions\Pages\ManageInteractions;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Interaction;
use App\Models\Quote;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InteractionResource extends Resource
{
    protected static ?string $model = Interaction::class;

    protected static ?string $modelLabel = 'interacción';

    protected static ?string $pluralModelLabel = 'seguimiento comercial';

    protected static ?string $navigationLabel = 'Seguimiento comercial';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|\UnitEnum|null $navigationGroup = 'Seguimiento de clientes y cotizaciones';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('inquiry_id')->label('Consulta / cliente')->relationship('inquiry', 'id')
                ->getOptionLabelFromRecordUsing(fn (Inquiry $record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Consulta').' · '.$record->created_at?->format('d/m/Y'))
                ->searchable()->preload()->required()->live(),
            Select::make('quote_id')->label('Cotización relacionada')->options(fn (Get $get): array => filled($get('inquiry_id'))
                ? Quote::query()->where('inquiry_id', $get('inquiry_id'))->orderByDesc('created_at')->pluck('quote_number', 'id')->all()
                : [])->searchable()->placeholder('Opcional'),
            Select::make('channel')->label('Canal')->options([
                'whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok',
                'llamada' => 'Llamada', 'presencial' => 'Presencial', 'correo' => 'Correo', 'otro' => 'Otro',
            ])->required(),
            Select::make('outcome')->label('Resultado')->options([
                'sin_respuesta' => 'Sin respuesta', 'pendiente' => 'Pendiente', 'interesado' => 'Interesado',
                'acepta' => 'Acepta', 'rechaza' => 'Rechaza', 'solicita_cambios' => 'Solicita cambios', 'otro' => 'Otro',
            ])->required(),
            DateTimePicker::make('occurred_at')->label('Fecha de contacto')->seconds(false)->default(now())->required(),
            Select::make('user_id')->label('Responsable')->relationship('user', 'name')->searchable()->preload()->default(fn () => auth()->id()),
            Textarea::make('notes')->label('Nota interna del contacto')->helperText('Registra el resultado y los detalles útiles para el equipo.')->rows(4)->required()->columnSpanFull(),
            TextInput::make('next_action')->label('Próxima actividad')->helperText('Ej.: llamar, enviar información o programar una cita.')->maxLength(255),
            DateTimePicker::make('next_action_at')->label('Fecha y hora del próximo contacto')->seconds(false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ViewColumn::make('timeline')->label('Actividad del cliente')->view('filament.tables.columns.interaction-timeline'),
        ])->filters([
            SelectFilter::make('client')->label('Historial por cliente')->options(fn (): array => Client::query()->orderBy('full_name')->pluck('full_name', 'id')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $clientId): Builder => $query->whereHas('inquiry', fn (Builder $inquiries): Builder => $inquiries->where('client_id', $clientId)))),
            SelectFilter::make('outcome')->label('Resultado')->options([
                'sin_respuesta' => 'Sin respuesta', 'pendiente' => 'Pendiente', 'interesado' => 'Interesado',
                'acepta' => 'Acepta', 'rechaza' => 'Rechaza', 'solicita_cambios' => 'Solicita cambios', 'otro' => 'Otro',
            ]),
        ])->recordActions([
            ViewAction::make()->label('Ver detalle'),
            EditAction::make()->label('Editar actividad'),
            DeleteAction::make()->label('Eliminar'),
        ])->defaultSort('occurred_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['inquiry.client', 'inquiry.eventType', 'quote', 'user']);
    }

    public static function getPages(): array
    {
        return ['index' => ManageInteractions::route('/')];
    }
}
