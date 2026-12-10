<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $fillable = [
        'client_id', 'quote_id', 'quote_version_id', 'event_type_id', 'venue_configuration_id', 'event_date',
        'start_time', 'end_time', 'adult_count', 'child_count', 'status', 'hold_expires_at', 'advance_paid_at',
        'created_by', 'cancelled_at', 'cancellation_reason', 'released_at', 'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date', 'hold_expires_at' => 'datetime', 'advance_paid_at' => 'datetime',
            'cancelled_at' => 'datetime', 'released_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            $event->created_by ??= auth()->id();
            $event->status ??= 'pending_advance';

            if ($event->status === 'pending_advance' && ! $event->hold_expires_at) {
                $event->hold_expires_at = now()->addDays(15);
            }
        });
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function quoteVersion()
    {
        return $this->belongsTo(QuoteVersion::class);
    }

    public function eventType()
    {
        return $this->belongsTo(EventType::class);
    }

    public function venueConfiguration()
    {
        return $this->belongsTo(VenueConfiguration::class);
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function installments()
    {
        return $this->hasMany(Installment::class);
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function supplierAssignments()
    {
        return $this->hasMany(SupplierAssignment::class);
    }

    public function staffAssignments()
    {
        return $this->hasMany(StaffAssignment::class);
    }

    public function tasks()
    {
        return $this->hasMany(EventTask::class);
    }

    public function syncReservationPaymentState(): void
    {
        if (in_array($this->status, ['cancelled', 'completed', 'released'], true)) {
            return;
        }

        $advances = $this->payments()
            ->where('payment_type', 'adelanto')
            ->where('status', 'registrado')
            ->orderBy('paid_at');
        $paidAdvance = (float) (clone $advances)->sum('amount');
        $requiredAdvance = $this->quoteVersion?->advance_amount;
        $advanceCompleted = $paidAdvance > 0
            && ($requiredAdvance === null || $paidAdvance >= (float) $requiredAdvance);

        if ($advanceCompleted) {
            $firstAdvanceAt = (clone $advances)->value('paid_at');
            $this->forceFill([
                'advance_paid_at' => $firstAdvanceAt,
                'status' => 'reserved',
                'released_at' => null,
            ])->saveQuietly();

            return;
        }

        $this->forceFill([
            'advance_paid_at' => null,
            'status' => $this->hold_expires_at?->isPast() ? 'released' : 'pending_advance',
            'released_at' => $this->hold_expires_at?->isPast() ? now() : null,
        ])->saveQuietly();
    }

    public function getNetPaidAttribute(): float
    {
        $received = (float) $this->payments()->where('status', 'registrado')->sum('amount');
        $refunded = (float) $this->refunds()->where('status', 'pagada')->sum('amount');

        return round($received - $refunded, 2);
    }

    public function getBalanceDueAttribute(): float
    {
        $contractTotal = (float) ($this->contracts()->whereIn('status', ['vigente', 'borrador'])->latest('version_number')->value('total_amount')
            ?? $this->quoteVersion?->total ?? 0);

        return max(0, round($contractTotal - $this->net_paid, 2));
    }
}
