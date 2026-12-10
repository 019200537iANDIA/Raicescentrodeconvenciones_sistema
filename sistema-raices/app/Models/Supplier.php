<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'service_type', 'contact_name', 'contact_phone', 'notes', 'is_active', 'deleted_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Supplier $supplier) => $supplier->forceFill(['deleted_by' => auth()->id()])->saveQuietly());
    }

    public function assignments()
    {
        return $this->hasMany(SupplierAssignment::class);
    }
}
