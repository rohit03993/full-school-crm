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

    public function mount(): void
    {
        parent::mount();

        if (! request()->boolean('steps')) {
            return;
        }

        $this->form->fill([
            'asks_one_by_one' => true,
            'name_field' => 'name',
            'mobile_field' => 'mobile',
            'parent_field' => 'parent_name',
            'ask_parent' => true,
            'student_label' => 'What is the student\'s name?',
            'parent_label' => 'Guardian\'s name?',
            'mobile_label' => 'WhatsApp number?',
            'questions' => [
                ['label' => 'Gender', 'options' => ['Male', 'Female', 'Other']],
                ['label' => 'Course or class', 'options' => ['Class 8', 'Class 9', 'Class 10']],
                ['label' => 'City', 'options' => []],
            ],
        ]);
    }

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
