<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Models\Event;
use App\Models\Installment;
use App\Models\Payment;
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

class PaymentResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $model = Payment::class;

    protected static ?string $modelLabel = 'pago';

    protected static ?string $pluralModelLabel = 'pagos y adelantos';

    protected static ?string $navigationLabel = 'Pagos y saldos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'Reservas y disponibilidad';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('event_id')->label('Reserva')->relationship('event', 'id')
                ->getOptionLabelFromRecordUsing(fn (Event $record): string => $record->client?->full_name.' · '.($record->eventType?->name ?? 'Evento').' · '.$record->event_date?->format('d/m/Y'))
                ->searchable()->preload()->required()->live()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('installment_id')->label('Cuota asociada')->options(fn (Get $get): array => filled($get('event_id'))
                ? Installment::query()->where('event_id', $get('event_id'))->orderBy('due_date')->get()
                    ->mapWithKeys(fn ($installment): array => [$installment->id => $installment->due_date->format('d/m/Y').' · S/ '.number_format((float) $installment->amount, 2)])->all()
                : [])->searchable()->placeholder('Pago sin cuota planificada')->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('payment_type')->label('Tipo de pago')->options([
                'adelanto' => 'Adelanto', 'cuota' => 'Cuota', 'saldo' => 'Saldo', 'otro' => 'Otro',
            ])->required()->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('amount')->label('Importe recibido')->numeric()->minValue(0.01)->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            TextInput::make('currency_code')->label('Moneda')->length(3)->default('PEN')->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('method')->label('Medio de pago')->options([
                'efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'yape' => 'Yape', 'plin' => 'Plin', 'tarjeta' => 'Tarjeta', 'otro' => 'Otro',
            ])->searchable()->required()->disabled(fn (string $operation): bool => $operation === 'edit'),
            DateTimePicker::make('paid_at')->label('Fecha y hora de pago')->seconds(false)->default(now())
                ->required()->disabled(fn (string $operation): bool => $operation === 'edit'),
            Select::make('status')->label('Estado del registro')->options([
                'registrado' => 'Registrado', 'anulado' => 'Anulado', 'reversado' => 'Reversado',
            ])->default('registrado')->required(),
            FileUpload::make('receipt_path')->label('Comprobante')->disk('local')->directory('private/receipts')->visibility('private')->acceptedFileTypes(['image/*', 'application/pdf'])->maxSize(10240)
                ->disabled(fn (string $operation): bool => $operation === 'edit'),
            Textarea::make('notes')->label('Observaciones')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('paid_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('event.client.full_name')->label('Cliente')->searchable(),
            TextColumn::make('event.event_date')->label('Evento')->date('d/m/Y'),
            TextColumn::make('payment_type')->label('Concepto')->badge(),
            TextColumn::make('amount')->label('Importe')->money(fn (Payment $record): string => $record->currency_code),
            TextColumn::make('method')->label('Medio'),
            TextColumn::make('recorder.name')->label('Registró')->placeholder('—'),
            TextColumn::make('status')->label('Estado')->badge(),
        ])->filters([
            SelectFilter::make('payment_type')->label('Tipo')->options(['adelanto' => 'Adelanto', 'cuota' => 'Cuota', 'saldo' => 'Saldo', 'otro' => 'Otro']),
            SelectFilter::make('status')->label('Estado')->options(['registrado' => 'Registrado', 'anulado' => 'Anulado', 'reversado' => 'Reversado']),
        ])->recordActions([
            EditAction::make()->label('Ver / anular'),
        ])->defaultSort('paid_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayments::route('/')];
    }
}
