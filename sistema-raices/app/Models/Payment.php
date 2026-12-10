<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Payment extends Model
{
    protected $fillable = ['event_id', 'installment_id', 'payment_type', 'amount', 'currency_code', 'method', 'receipt_path', 'paid_at', 'recorded_by', 'status', 'notes'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Payment $payment): void {
            $payment->recorded_by ??= auth()->id();
            $payment->paid_at ??= now();
        });

        static::saving(function (Payment $payment): void {
            if ($payment->amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'El pago debe ser mayor a cero.']);
            }

            if ($payment->installment_id && ! Installment::query()->whereKey($payment->installment_id)->where('event_id', $payment->event_id)->exists()) {
                throw ValidationException::withMessages(['installment_id' => 'La cuota seleccionada pertenece a otro evento.']);
            }
        });

        static::saved(function (Payment $payment): void {
            $payment->event?->syncReservationPaymentState();

            if ($payment->installment) {
                $paid = (float) $payment->installment->payments()->where('status', 'registrado')->sum('amount');
                $payment->installment->update([
                    'status' => $paid >= (float) $payment->installment->amount ? 'pagada' : ($paid > 0 ? 'parcial' : 'pendiente'),
                ]);
            }
        });
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function installment()
    {
        return $this->belongsTo(Installment::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
