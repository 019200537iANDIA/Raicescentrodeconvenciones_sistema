<?php

namespace App\Models;

use App\Support\Quotes\AttendeeRules;
use Illuminate\Database\Eloquent\Model;

class QuoteVersion extends Model
{
    protected $fillable = [
        'quote_id', 'legacy_quote_number', 'legacy_source_hash', 'version_number', 'package_id', 'created_by', 'reason', 'currency_code',
        'subtotal', 'discount_total', 'total', 'price_per_adult', 'price_per_child',
        'event_type_name_snapshot', 'event_date_snapshot', 'venue_configuration_name_snapshot',
        'total_attendees_snapshot', 'adult_count_snapshot', 'child_count_snapshot',
        'advance_percent', 'advance_amount', 'sent_at', 'valid_until', 'customer_accepted_at', 'pdf_path', 'is_current',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'total' => 'decimal:2',
            'advance_percent' => 'decimal:2', 'advance_amount' => 'decimal:2',
            'event_date_snapshot' => 'date',
            'total_attendees_snapshot' => 'integer', 'adult_count_snapshot' => 'integer', 'child_count_snapshot' => 'integer',
            'sent_at' => 'datetime', 'valid_until' => 'datetime', 'customer_accepted_at' => 'datetime',
            'is_current' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (QuoteVersion $version): void {
            $version->version_number ??= ((int) static::query()->where('quote_id', $version->quote_id)->max('version_number')) + 1;
            $version->created_by ??= auth()->id();
            $version->sent_at ??= now();
            $version->valid_until ??= $version->sent_at->copy()->addDays(15);
            $version->is_current = true;
        });

        static::created(function (QuoteVersion $version): void {
            static::query()->where('quote_id', $version->quote_id)
                ->whereKeyNot($version->getKey())->update(['is_current' => false]);
        });

        static::saving(function (QuoteVersion $version): void {
            $version->advance_amount = round((float) $version->total * (float) $version->advance_percent / 100, 2);
        });
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function lines()
    {
        return $this->hasMany(QuoteLine::class);
    }

    public function adjustments()
    {
        return $this->hasMany(QuoteAdjustment::class);
    }

    public function recalculateTotals(): void
    {
        $lines = $this->lines()->get();
        $subtotal = round($lines->sum(fn (QuoteLine $line): float => (float) $line->quantity * (float) $line->internal_unit_price), 2);
        $lineDiscount = round($lines->sum(fn (QuoteLine $line): float => (float) $line->line_discount), 2);
        $adjustments = $this->adjustments()->get();
        $adjustmentDiscount = $adjustments->where('adjustment_type', 'descuento')->sum('amount');
        $adjustmentSurcharge = $adjustments->where('adjustment_type', 'recargo')->sum('amount');
        $adjustmentCorrection = $adjustments->where('adjustment_type', 'correccion')->sum('amount');
        $discount = round($lineDiscount + $adjustmentDiscount, 2);
        $total = max(0, round($subtotal - $discount + $adjustmentSurcharge + $adjustmentCorrection, 2));
        $eventTypeName = $this->event_type_name_snapshot ?? $this->quote?->eventType?->name;
        $usesAdultChildDistribution = AttendeeRules::usesAdultChildDistribution($eventTypeName);
        $totalAttendees = (int) ($this->total_attendees_snapshot ?? $this->quote?->total_attendees ?? 0);
        $adultCount = (int) ($this->adult_count_snapshot ?? $this->quote?->adult_count ?? 0);
        $childCount = (int) ($this->child_count_snapshot ?? $this->quote?->child_count ?? 0);
        $adultMenuTotal = $lines->sum(fn (QuoteLine $line): float => str_starts_with((string) $line->service?->selection_group, 'adult_')
            ? (float) $line->line_total
            : 0);
        $childMenuTotal = $lines->sum(fn (QuoteLine $line): float => str_starts_with((string) $line->service?->selection_group, 'child_')
            ? (float) $line->line_total
            : 0);

        if (! $usesAdultChildDistribution || $totalAttendees < 1) {
            $pricePerAdult = $totalAttendees > 0 ? round($total / $totalAttendees, 2) : null;
            $pricePerChild = null;
        } else {
            $sharedPricePerPerson = max(0, $total - $adultMenuTotal - $childMenuTotal) / $totalAttendees;
            $pricePerAdult = $adultCount > 0 ? round($sharedPricePerPerson + ($adultMenuTotal / $adultCount), 2) : null;
            $pricePerChild = $childCount > 0 ? round($sharedPricePerPerson + ($childMenuTotal / $childCount), 2) : null;
        }

        $this->forceFill([
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'total' => $total,
            'advance_amount' => round($total * (float) $this->advance_percent / 100, 2),
            'price_per_adult' => $pricePerAdult,
            'price_per_child' => $pricePerChild,
        ])->saveQuietly();
    }
}
