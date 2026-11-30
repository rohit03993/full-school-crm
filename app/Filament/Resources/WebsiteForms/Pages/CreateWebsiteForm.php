<?php

namespace App\Filament\Resources\WebsiteForms\Pages;

use App\Filament\Resources\WebsiteForms\WebsiteFormResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateWebsiteForm extends CreateRecord
{
    protected static string $resource = WebsiteFormResource::class;

    protected static ?string $title = 'New website form';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = WebsiteFormResource::prepareFormData($data);
        $data['created_by'] = Auth::id();
        $data['status'] = 'draft';

        if ($data['whatsapp_enabled'] && blank($data['whatsapp_live_campaign_id'] ?? null)) {
            throw ValidationException::withMessages([
                'whatsapp_live_campaign_id' => 'Choose a live campaign before turning WhatsApp on.',
            ]);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
