<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Filament\Concerns\ShowsCrmPageHint;
use App\Filament\Pages\StudentSearchPage;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\User;
use App\Services\LeadAssignmentService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListEnquiries extends ListRecords
{
    use ShowsCrmPageHint;

    protected static function crmHintKey(): ?string
    {
        return 'enquiries.list';
    }

    protected static string $resource = EnquiryResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All Leads')
                ->badge(fn (): int => Enquiry::query()->activeLeads()->count()),
            'central_team' => Tab::make('Central Team')
                ->icon(Heroicon::OutlinedUserGroup)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(function (Builder $inner): void {
                    $inner->where('lead_source', LeadSource::LeadSquared->value)
                        ->orWhereNotNull('leadsquared_prospect_id');
                }))
                ->badge(fn (): int => Enquiry::query()
                    ->activeLeads()
                    ->where(function (Builder $inner): void {
                        $inner->where('lead_source', LeadSource::LeadSquared->value)
                            ->orWhereNotNull('leadsquared_prospect_id');
                    })
                    ->count())
                ->badgeColor('primary'),
            'unassigned' => Tab::make('Unassigned')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('calling_assigned_at'))
                ->badge(fn (): int => Enquiry::query()->activeLeads()->whereNull('calling_assigned_at')->count())
                ->badgeColor('warning'),
            'direct' => Tab::make('Website & Walk-in')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('lead_source', [
                    LeadSource::Website->value,
                    LeadSource::WalkIn->value,
                    LeadSource::WhatsApp->value,
                    LeadSource::WhatsAppAd->value,
                ]))
                ->badge(fn (): int => Enquiry::query()
                    ->activeLeads()
                    ->whereIn('lead_source', [
                        LeadSource::Website->value,
                        LeadSource::WalkIn->value,
                        LeadSource::WhatsApp->value,
                        LeadSource::WhatsAppAd->value,
                    ])
                    ->count()),
        ];
    }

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
                ->modalDescription('Every lead in the current filter or tab that is not assigned yet goes to this caller. Choose a tab (like Central Team) or a filter (school, class, stream, city, source) first.')
                ->action(function (array $data): void {
                    $filters = $this->tableFilters ?? [];
                    $hasNarrowFilter = filled($filters['lead_school_tag_id']['value'] ?? null)
                        || filled($filters['lead_class_tag_id']['value'] ?? null)
                        || filled($filters['lead_source']['value'] ?? null)
                        || filled($filters['central_team_stream']['value'] ?? null)
                        || filled($filters['city']['value'] ?? null)
                        || filled($filters['central_team_sub_source']['value'] ?? null)
                        || in_array($this->activeTab, ['central_team', 'direct'], true);

                    if (! $hasNarrowFilter) {
                        Notification::make()
                            ->title('Choose a tab or filter first')
                            ->body('Pick a tab (like Central Team) or filter by school, class, stream, city, or source before bulk assigning.')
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
                                'Assigned from the filtered leads list.',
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
