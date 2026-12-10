<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class OperationalModules extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected string $view = 'filament.widgets.operational-modules';
}
