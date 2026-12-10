<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffAssignment extends Model
{
    protected $fillable = ['event_id', 'staff_id', 'event_role', 'notes', 'status', 'replacement_for_assignment_id', 'assigned_by'];

    protected static function booted(): void
    {
        static::creating(fn (StaffAssignment $assignment) => $assignment->assigned_by ??= auth()->id());
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function replacementFor()
    {
        return $this->belongsTo(self::class, 'replacement_for_assignment_id');
    }
}
