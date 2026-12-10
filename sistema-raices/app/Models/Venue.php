<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Venue extends Model
{
    protected $fillable = [
        'code', 'name', 'venue_type', 'capacity', 'access_restrictions', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function configurations()
    {
        return $this->belongsToMany(VenueConfiguration::class, 'venue_configuration_items');
    }
}
