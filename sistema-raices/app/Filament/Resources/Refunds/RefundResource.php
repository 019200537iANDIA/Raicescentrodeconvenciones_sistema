<?php

namespace App\Filament\Resources\Refunds;

use App\Filament\Resources\Refunds\Pages\ManageRefunds;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Refund;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RefundResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $model = Refund::class;

    protected static ?string $modelLabel = 'devolución';

    protected static ?string $pluralModelLabel = 'devoluciones';

    protected static ?string $navigationLabel = 'Devoluciones';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('event_id')->label('Reserva')->relationship('event', 'id')
                ->getOptionLabelFromRecordUsing(fn (Event $record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Evento').' · '.$record->event_date?->format('d/m/Y'))
                ->searchable()->preload()->required()->live()->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('source_payment_id')->label('Pago relacionado')->options(fn (Get $get): array => filled($get('event_id'))
                ? Payment::query()->where('event_id', $get('event_id'))->where('status', 'registrado')->orderByDesc('paid_at')->get()
                    ->mapWithKeys(fn (Payment $payment): array => [$payment->id => $payment->paid_at->format('d/m/Y').' · S/ '.number_format((float) $payment->amount, 2).' · '.$payment->payment_type])->all()
                : [])->searchable()->placeholder('Devolución parcial del total pagado')->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('amount')->label('Importe a devolver')->numeric()->minValue(0.01)->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('status')->label('Estado')->options([
                'solicitada' => 'Solicitada', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada', 'pagada' => 'Pagada',
            ])->default('solicitada')->required(),
            Textarea::make('reason')->label('Motivo')->required()->rows(3)->columnSpanFull()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            FileUpload::make('receipt_path')->label('Comprobante de devolución')->disk('local')->directory('private/refunds')->visibility('private')->acceptedFileTypes(['image/*', 'application/pdf'])->maxSize(10240),
            DateTimePicker::make('refunded_at')->label('Devuelta el')->seconds(false)->disabled(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Solicitada')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('event.client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('sourcePayment.payment_type')->label('Pago origen')->placeholder('Saldo pagado'),
            TextColumn::make('amount')->label('Importe')->money('PEN'),
            TextColumn::make('reason')->label('Motivo')->limit(60),
            TextColumn::make('status')->label('Estado')->badge(),
            TextColumn::make('refunded_at')->label('Devuelta')->dateTime('d/m/Y H:i')->placeholder('Pendiente'),
        ])->filters([
            SelectFilter::make('status')->label('Estado')->options([
                'solicitada' => 'Solicitada', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada', 'pagada' => 'Pagada',
            ]),
        ])->recordActions([
            EditAction::make()->label('Revisar devolución'),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageRefunds::route('/')];
    }
}
