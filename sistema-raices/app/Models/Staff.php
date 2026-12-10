<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Staff extends Model
{
    use SoftDeletes;

    protected $fillable = ['full_name', 'function_name', 'phone', 'is_active', 'deleted_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Staff $staff) => $staff->forceFill(['deleted_by' => auth()->id()])->saveQuietly());
    }

    public function assignments()
    {
        return $this->hasMany(StaffAssignment::class);
    }
}
