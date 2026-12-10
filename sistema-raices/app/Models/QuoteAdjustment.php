<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteAdjustment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'quote_version_id', 'pricing_rule_id', 'adjustment_type', 'reason', 'amount', 'authorized_by', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'applied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (QuoteAdjustment $adjustment) => $adjustment->version?->recalculateTotals());
        static::deleted(fn (QuoteAdjustment $adjustment) => $adjustment->version?->recalculateTotals());
    }

    public function version()
    {
        return $this->belongsTo(QuoteVersion::class, 'quote_version_id');
    }

    public function authorizedBy()
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}
