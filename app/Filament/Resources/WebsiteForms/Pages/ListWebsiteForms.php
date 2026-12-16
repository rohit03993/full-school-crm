<?php

namespace App\Filament\Resources\WebsiteForms\Pages;

use App\Filament\Resources\WebsiteForms\WebsiteFormResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebsiteForms extends ListRecords
{
    protected static string $resource = WebsiteFormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('createSteps')
                ->label('New one-by-one form')
                ->url(WebsiteFormResource::getUrl('create').'?steps=1'),
        ];
    }
}
