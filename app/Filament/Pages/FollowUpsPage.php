<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Services\FollowUpWorklistService;
use App\Support\CrmAccess;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class FollowUpsPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 40;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::followUps();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::followUps();
    }

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries)
            && ! FeatureGate::enabled(LicenseFeature::Calls)) {
            return false;
        }

        return CrmAccess::can(Auth::user(), CrmPermission::LeadsViewAssigned);
    }

    public function getSubheading(): ?string
    {
        $viewer = Auth::user();

        if ($viewer && app(FollowUpWorklistService::class)->canViewAllFollowUps($viewer)) {
            return 'Lead follow-ups across all staff. Enrolled student callbacks are managed separately under Students → Student follow-ups.';
        }

        return 'Your assigned lead callbacks and visit follow-ups. Open a lead to log the call and schedule the next date.';
    }

    /**
     * @var Collection<int, \App\Models\Visit>
     */
    public Collection $dueVisits;

    /**
     * @var Collection<int, \App\Models\Visit>
     */
    public Collection $upcomingVisits;

    /**
     * @var Collection<int, \App\Models\Student>
     */
    public Collection $dueCallFollowUps;

    /**
     * @var Collection<int, \App\Models\Student>
     */
    public Collection $upcomingCallFollowUps;

    public int $dueVisitsTotal = 0;

    public int $upcomingVisitsTotal = 0;

    public int $dueCallFollowUpsTotal = 0;

    public int $upcomingCallFollowUpsTotal = 0;

    public function mount(FollowUpWorklistService $worklist): void
    {
        $viewer = Auth::user();
        abort_unless($viewer, 403);

        $this->dueVisits = $worklist->dueLeadVisits($viewer);
        $this->upcomingVisits = $worklist->upcomingLeadVisits($viewer);
        $this->dueCallFollowUps = $worklist->dueCallFollowUps($viewer);
        $this->upcomingCallFollowUps = $worklist->upcomingCallFollowUps($viewer);

        $this->dueVisitsTotal = $worklist->dueLeadVisitsCount($viewer);
        $this->upcomingVisitsTotal = $worklist->upcomingLeadVisitsCount($viewer);
        $this->dueCallFollowUpsTotal = $worklist->dueCallFollowUpCount($viewer);
        $this->upcomingCallFollowUpsTotal = $worklist->upcomingCallFollowUpsCount($viewer);
    }

    public static function getNavigationBadge(): ?string
    {
        $viewer = Auth::user();

        if (! $viewer) {
            return null;
        }

        $count = app(FollowUpWorklistService::class)->leadDueCount($viewer);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.follow-ups-worklist')
                ->viewData(fn (): array => [
                    'dueVisits' => $this->dueVisits,
                    'upcomingVisits' => $this->upcomingVisits,
                    'dueCallFollowUps' => $this->dueCallFollowUps,
                    'upcomingCallFollowUps' => $this->upcomingCallFollowUps,
                    'dueVisitsTotal' => $this->dueVisitsTotal,
                    'upcomingVisitsTotal' => $this->upcomingVisitsTotal,
                    'dueCallFollowUpsTotal' => $this->dueCallFollowUpsTotal,
                    'upcomingCallFollowUpsTotal' => $this->upcomingCallFollowUpsTotal,
                    'listLimit' => FollowUpWorklistService::LIST_LIMIT,
                    'worklist' => app(FollowUpWorklistService::class),
                    'canViewAllFollowUps' => Auth::user()
                        ? app(FollowUpWorklistService::class)->canViewAllFollowUps(Auth::user())
                        : false,
                    'studentFollowUpsUrl' => StudentFollowUpsPage::canAccess()
                        ? StudentFollowUpsPage::getUrl()
                        : null,
                    'studentDueCount' => Auth::user() && StudentFollowUpsPage::canAccess()
                        ? app(FollowUpWorklistService::class)->studentDueCount(Auth::user())
                        : 0,
                ]),
        ]);
    }
}
