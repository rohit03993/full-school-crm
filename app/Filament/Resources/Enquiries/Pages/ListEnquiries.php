<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Enums\CrmPermission;
use App\Filament\Concerns\ShowsCrmPageHint;
use App\Filament\Pages\StudentSearchPage;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\User;
use App\Services\LeadAssignmentService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ListEnquiries extends ListRecords
{
    use ShowsCrmPageHint;

    protected static function crmHintKey(): ?string
    {
        return 'enquiries.list';
    }

    protected static string $resource = EnquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assignFilteredForCalling')
                ->label('Assign this filter')
                ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                ->form([
                    Select::make('staff_user_id')
                        ->label('Caller')
                        ->options(fn (): array => LeadAssignmentService::activeStaffOptions())
                        ->searchable()
                        ->required()
                        ->native(false),
                ])
                ->modalHeading('Assign these leads')
                ->modalDescription('Every lead in the current filter that is not assigned yet goes to this caller. Choose a school or a class first, then press the filter Apply button.')
                ->action(function (array $data): void {
                    $filters = $this->tableFilters ?? [];
                    $school = $filters['lead_school_tag_id']['value'] ?? null;
                    $class = $filters['lead_class_tag_id']['value'] ?? null;

                    if (blank($school) && blank($class)) {
                        Notification::make()
                            ->title('Choose a school or class')
                            ->body('Filter by a school or a class, press Apply, then assign. This keeps the rest of the lead list as it is.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $staff = User::query()->findOrFail($data['staff_user_id']);
                    $assignedBy = Auth::user();

                    if (! $assignedBy instanceof User) {
                        return;
                    }

                    $query = $this->getFilteredTableQuery();

                    if ($query === null) {
                        return;
                    }

                    $count = 0;

                    $query
                        ->whereNull('calling_assigned_at')
                        ->reorder()
                        ->orderBy('id')
                        ->chunkById(100, function ($enquiries) use ($staff, $assignedBy, &$count): void {
                            $count += app(LeadAssignmentService::class)->assignManyForCalling(
                                $enquiries,
                                $staff,
                                $assignedBy,
                                'Assigned from the school and class filter.',
                            );
                        });

                    Notification::make()
                        ->title($count > 0 ? 'Leads assigned' : 'Nothing new to assign')
                        ->body($count > 0
                            ? "{$count} lead(s) assigned to {$staff->name}."
                            : 'Every lead in this filter is already assigned.')
                        ->success()
                        ->send();
                }),
            Action::make('deleteTheseLeads')
                ->label('Delete these leads')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => app(UncalledExcelLeadDeleteService::class)->isSuperAdmin(Auth::user()))
                ->requiresConfirmation()
                ->modalHeading('Delete these leads')
                ->modalDescription(function (): string {
                    $preview = app(UncalledExcelLeadDeleteService::class)->previewLeadQuery($this->getFilteredTableQuery());

                    return $preview['removable'].' leads in this list will be removed. Website, Excel, and office leads are included. '
                        .$preview['kept'].' will stay because the child has joined, fees are saved, or attendance is saved.';
                })
                ->modalSubmitActionLabel('Delete these leads')
                ->action(function (): void {
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();

                    if (! $actor instanceof User || $query === null) {
                        return;
                    }

                    $ids = (clone $query)->reorder()->select('enquiries.id')->pluck('enquiries.id')->all();
                    $result = app(UncalledExcelLeadDeleteService::class)->deleteLeadIds(
                        $actor,
                        $ids,
                        'All leads list',
                    );

                    $notice = app(UncalledExcelLeadDeleteService::class)->leadResultNotice($result['removed'], $result['kept']);

                    $notification = Notification::make()
                        ->title($notice['title'])
                        ->body($notice['body']);

                    ($notice['warning'] ? $notification->warning() : $notification->success())->send();
                }),
            Action::make('newLead')
                ->label('New Lead')
                ->icon(Heroicon::OutlinedMagnifyingGlass)
                ->url(StudentSearchPage::getUrl()),
        ];
    }
}
