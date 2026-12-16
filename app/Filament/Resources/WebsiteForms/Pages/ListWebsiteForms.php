<?php

namespace App\Filament\Resources\WebsiteForms\Pages;

use App\Filament\Resources\WebsiteForms\WebsiteFormResource;
use App\Support\ContactWebsiteForm;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebsiteForms extends ListRecords
{
    protected static string $resource = WebsiteFormResource::class;

    public function mount(): void
    {
        ContactWebsiteForm::form();

        parent::mount();
    }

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
