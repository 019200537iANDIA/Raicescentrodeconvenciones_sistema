<?php

namespace App\Filament\Resources\EventTypes\Pages;

use App\Filament\Resources\EventTypes\EventTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEventType extends \App\Filament\Resources\Pages\CreateRecord
{
    protected static string $resource = EventTypeResource::class;
}
