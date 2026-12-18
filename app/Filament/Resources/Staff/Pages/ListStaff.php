<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Enums\CrmPermission;
use App\Enums\RoleName;
use App\Filament\Concerns\ShowsCrmPageHint;
use App\Filament\Pages\BulkStaffImportPage;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\User;
use App\Services\FaceVerify\FaceVerifyGateService;
use App\Services\StaffEmployeeCodeService;
use App\Support\CrmAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListStaff extends ListRecords
{
    use ShowsCrmPageHint;

    protected static function crmHintKey(): ?string
    {
        return 'staff.list';
    }

    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assignMissingStaffIds')
                ->label('Assign missing Staff IDs')
                ->icon(Heroicon::OutlinedHashtag)
                ->color('gray')
                ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::StaffManage))
                ->requiresConfirmation()
                ->modalHeading('Assign missing Staff IDs')
                ->modalDescription('Staff without a Staff ID get the next free number from 1001 upward. Anyone who already has an ID (STF012, etc.) is left unchanged. They will then appear on Staff attendance and can sync to Face/RFID.')
                ->action(function (): void {
                    $result = app(StaffEmployeeCodeService::class)->backfillMissing();

                    Notification::make()
                        ->title('Staff IDs updated')
                        ->body($result['assigned'].' assigned · '.$result['skipped'].' already had an ID')
                        ->success()
                        ->send();
                }),
            Action::make('importStaff')
                ->label('Import staff')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(BulkStaffImportPage::getUrl())
                ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::StaffManage)),
            Action::make('syncAllFaceVerify')
                ->label('Sync all to Face API')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => (bool) config('face_verify.enabled', false)
                    && (Auth::user()?->hasRole(RoleName::SuperAdmin->value) ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    $users = User::query()
                        ->where('is_active', true)
                        ->whereHas('staffProfile', fn (Builder $q) => $q->whereNotNull('employee_code')->where('employee_code', '!=', ''))
                        ->with('staffProfile')
                        ->get();

                    try {
                        $result = app(FaceVerifyGateService::class)->syncStaffMembers($users);

                        Notification::make()
                            ->title('Staff synced to Face API')
                            ->body(($result['synced'] ?? 0).' staff member(s) synced.')
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('Face API sync failed')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
