<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierAssignment extends Model
{
    protected $fillable = ['event_id', 'supplier_id', 'item_or_service', 'specification', 'quantity', 'order_deadline', 'delivery_at', 'work_schedule', 'status', 'change_notes', 'assigned_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'order_deadline' => 'datetime', 'delivery_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (SupplierAssignment $assignment) => $assignment->assigned_by ??= auth()->id());
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
