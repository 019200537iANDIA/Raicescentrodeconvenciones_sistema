<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Refund extends Model
{
    protected $fillable = ['event_id', 'source_payment_id', 'amount', 'reason', 'status', 'requested_by', 'approved_by', 'refunded_at', 'receipt_path'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Refund $refund): void {
            $refund->requested_by ??= auth()->id();
        });

        static::saving(function (Refund $refund): void {
            if ($refund->amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'La devolución debe ser mayor a cero.']);
            }

            if ($refund->status !== 'pagada') {
                return;
            }

            $refund->approved_by ??= auth()->id();
            $refund->refunded_at ??= now();

            $event = $refund->event;
            $refundableAmount = $refund->source_payment_id
                ? (float) Payment::query()->whereKey($refund->source_payment_id)->where('event_id', $refund->event_id)->where('status', 'registrado')->value('amount')
                    - (float) static::query()->where('source_payment_id', $refund->source_payment_id)->where('status', 'pagada')->whereKeyNot($refund->getKey())->sum('amount')
                : (float) $event?->payments()->where('status', 'registrado')->sum('amount')
                    - (float) static::query()->where('event_id', $refund->event_id)->where('status', 'pagada')->whereKeyNot($refund->getKey())->sum('amount');

            if ($refund->amount > $refundableAmount) {
                throw ValidationException::withMessages(['amount' => 'El importe supera los pagos registrados que aún pueden devolverse.']);
            }
        });
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function sourcePayment()
    {
        return $this->belongsTo(Payment::class, 'source_payment_id');
    }
}
