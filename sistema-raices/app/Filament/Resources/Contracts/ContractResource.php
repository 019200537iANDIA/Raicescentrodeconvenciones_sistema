<?php

namespace App\Filament\Resources\Contracts;

use App\Filament\Resources\Contracts\Pages\ManageContracts;
use App\Models\Contract;
use App\Models\Event;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\SpatieLaravelMediaLibraryPlugin\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ContractResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $model = Contract::class;

    protected static ?string $modelLabel = 'contrato';

    protected static ?string $pluralModelLabel = 'contratos';

    protected static ?string $navigationLabel = 'Contratos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('event_id')->label('Reserva')->relationship('event', 'id')
                ->getOptionLabelFromRecordUsing(fn (Event $record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Evento').' · '.$record->event_date?->format('d/m/Y'))
                ->searchable()->preload()->required()->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    $event = filled($state) ? Event::query()->with('quoteVersion')->find((int) $state) : null;
                    $set('total_amount', $event?->quoteVersion?->total);
                    $set('terms_snapshot', self::defaultTerms($event));
                }),
            Select::make('status')->label('Estado')->options([
                'borrador' => 'Borrador', 'vigente' => 'Vigente', 'reemplazado' => 'Reemplazado', 'cancelado' => 'Cancelado',
            ])->default('borrador')->required(),
            TextInput::make('total_amount')->label('Importe del contrato')->numeric()->minValue(0)->required(),
            KeyValue::make('terms_snapshot')->label('Condiciones acordadas')->keyLabel('Dato')->valueLabel('Condición')
                ->addActionLabel('Añadir condición')->columnSpanFull(),
            SpatieMediaLibraryFileUpload::make('documento_firmado')
                ->label('Documento firmado')
                ->collection('documentos')
                ->disk('local')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf'])
                ->maxSize(20480)
                ->columnSpanFull(),
            TextInput::make('document_path')->label('Ruta de documento anterior')->maxLength(500)->disabled()->dehydrated(false)->columnSpanFull(),
            DateTimePicker::make('issued_at')->label('Emitido el')->seconds(false),
            DateTimePicker::make('signed_at')->label('Firmado el')->seconds(false),
        ])->columns(2);
    }

    /** @return array<string, mixed> */
    private static function defaultTerms(?Event $event): array
    {
        if (! $event) {
            return [];
        }

        return [
            'cliente' => $event->client?->full_name,
            'evento' => $event->eventType?->name,
            'fecha' => $event->event_date?->format('d/m/Y'),
            'asistentes' => (int) $event->adult_count + (int) $event->child_count ?: $event->quote?->total_attendees,
            'local' => $event->venueConfiguration?->name,
            'total' => $event->quoteVersion?->total,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('event.client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('event.event_date')->label('Evento')->date('d/m/Y')->sortable(),
            TextColumn::make('version_number')->label('Versión'),
            TextColumn::make('status')->label('Estado')->badge(),
            TextColumn::make('total_amount')->label('Total')->money('PEN'),
            TextColumn::make('signed_at')->label('Firmado')->dateTime('d/m/Y')->placeholder('Pendiente'),
        ])->filters([
            SelectFilter::make('status')->label('Estado')->options([
                'borrador' => 'Borrador', 'vigente' => 'Vigente', 'reemplazado' => 'Reemplazado', 'cancelado' => 'Cancelado',
            ]),
        ])->recordActions([
            EditAction::make()->label('Editar'),
            DeleteAction::make()->label('Eliminar borrador')->visible(fn (Contract $record): bool => $record->status === 'borrador'),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageContracts::route('/')];
    }
}
