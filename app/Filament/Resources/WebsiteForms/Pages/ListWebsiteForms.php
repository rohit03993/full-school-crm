<?php

namespace App\Filament\Resources\WebsiteForms\Pages;

use App\Filament\Resources\WebsiteForms\WebsiteFormResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebsiteForms extends ListRecords
{
    protected static string $resource = WebsiteFormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
