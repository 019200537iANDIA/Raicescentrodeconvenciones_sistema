<?php

namespace App\Filament\Resources\Pages;

use Filament\Resources\Pages\EditRecord as BaseEditRecord;

abstract class EditRecord extends BaseEditRecord
{
    protected function getSavedNotificationTitle(): ?string
    {
        return 'Se guardó exitosamente';
    }
}
