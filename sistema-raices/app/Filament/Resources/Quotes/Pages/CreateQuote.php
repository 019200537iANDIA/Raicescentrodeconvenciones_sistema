<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Filament\Resources\Quotes\QuoteResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateQuote extends \App\Filament\Resources\Pages\CreateRecord
{
    protected static string $resource = QuoteResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(CreateQuoteVersionFromCatalog::class)->create($data);
    }
}
