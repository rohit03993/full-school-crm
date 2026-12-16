<?php

namespace App\Filament\Resources\WebsiteForms\Pages;

use App\Enums\WebsiteFormStatus;
use App\Filament\Resources\WebsiteForms\WebsiteFormResource;
use App\Models\WebsiteForm;
use App\Services\WebsiteFormKeyService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class EditWebsiteForm extends EditRecord
{
    protected static string $resource = WebsiteFormResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $fields = $record instanceof WebsiteForm ? ($record->template_fields ?? []) : [];
        $data['template_fields_text'] = implode("\n", $fields);
        $data['ask_parent'] = $record instanceof WebsiteForm && filled($record->parent_field);
        $data['student_label'] = $record instanceof WebsiteForm ? $record->prompt('student') : 'What is the student\'s name?';
        $data['parent_label'] = $record instanceof WebsiteForm ? $record->prompt('parent') : 'Guardian\'s name?';
        $data['mobile_label'] = $record instanceof WebsiteForm ? $record->prompt('mobile') : 'WhatsApp number?';
        $data['questions'] = $record instanceof WebsiteForm ? $record->questions() : [];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = WebsiteFormResource::prepareFormData($data);

        if ($this->record instanceof WebsiteForm && $this->record->is_contact_page === true) {
            $data['asks_one_by_one'] = true;
            $data['is_contact_page'] = true;
        }

        if ($data['whatsapp_enabled'] && blank($data['whatsapp_live_campaign_id'] ?? null)) {
            throw ValidationException::withMessages([
                'whatsapp_live_campaign_id' => 'Choose a live campaign before turning WhatsApp on.',
            ]);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Approve')
                ->icon('heroicon-o-check')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof WebsiteForm && $this->record->status === WebsiteFormStatus::Draft)
                ->action(function (): void {
                    $this->record->update(['status' => WebsiteFormStatus::Active]);
                    $this->record->refresh();

                    Notification::make()
                        ->title('Form approved')
                        ->body('Copy the form link, or give the website the API address and key.')
                        ->success()
                        ->send();
                }),
            Action::make('pause')
                ->label('Pause')
                ->icon('heroicon-o-pause')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof WebsiteForm && $this->record->status === WebsiteFormStatus::Active)
                ->action(function (): void {
                    $this->record->update(['status' => WebsiteFormStatus::Draft]);
                    $this->record->refresh();

                    Notification::make()
                        ->title('Form paused')
                        ->body('New leads from this form are refused. Leads already saved stay in the list.')
                        ->warning()
                        ->send();
                }),
            Action::make('generateKey')
                ->label('Generate API key')
                ->icon('heroicon-o-key')
                ->requiresConfirmation()
                ->modalDescription('The previous key for this form stops working. Copy the new key now. It is not shown again.')
                ->action(function (WebsiteFormKeyService $keys): void {
                    $plain = $keys->issue($this->record, Auth::user());
                    $this->record->unsetRelation('keys');

                    Notification::make()
                        ->title('Copy this API key now')
                        ->body($plain)
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
