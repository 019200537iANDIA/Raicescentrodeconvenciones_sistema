<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VenueConfiguration extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function venues()
    {
        return $this->belongsToMany(Venue::class, 'venue_configuration_items');
    }
}
