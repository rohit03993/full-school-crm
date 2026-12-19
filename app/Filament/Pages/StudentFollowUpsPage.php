<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Services\FollowUpWorklistService;
use App\Support\CrmAccess;
use App\Support\CrmHint;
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

class StudentFollowUpsPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowUpRight;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?string $slug = 'student-follow-ups';

    /** Right below Student call log (sort 11) in Students group. */
    protected static ?int $navigationSort = 12;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_STUDENTS;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::studentFollowUps();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::studentFollowUps();
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('students.followups');
    }

    public static function getNavigationTooltip(): ?string
    {
        return CrmHint::navigationTooltip('students.followups');
    }

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)
            && ! FeatureGate::enabled(LicenseFeature::Admissions)) {
            return false;
        }

        return CrmAccess::can(Auth::user(), CrmPermission::StudentsView);
    }

    /**
     * @var Collection<int, \App\Models\Student>
     */
    public Collection $dueEnrolledCallFollowUps;

    /**
     * @var Collection<int, \App\Models\Student>
     */
    public Collection $upcomingEnrolledCallFollowUps;

    /**
     * @var Collection<int, \App\Models\Visit>
     */
    public Collection $dueEnrolledVisits;

    /**
     * @var Collection<int, \App\Models\Visit>
     */
    public Collection $upcomingEnrolledVisits;

    public int $dueEnrolledCallFollowUpsTotal = 0;

    public int $upcomingEnrolledCallFollowUpsTotal = 0;

    public int $dueEnrolledVisitsTotal = 0;

    public int $upcomingEnrolledVisitsTotal = 0;

    public function mount(FollowUpWorklistService $worklist): void
    {
        $viewer = Auth::user();
        abort_unless($viewer, 403);

        $this->dueEnrolledCallFollowUps = $worklist->dueEnrolledCallFollowUps($viewer);
        $this->upcomingEnrolledCallFollowUps = $worklist->upcomingEnrolledCallFollowUps($viewer);
        $this->dueEnrolledVisits = $worklist->dueEnrolledVisits($viewer);
        $this->upcomingEnrolledVisits = $worklist->upcomingEnrolledVisits($viewer);

        $this->dueEnrolledCallFollowUpsTotal = $worklist->dueEnrolledCallFollowUpCount($viewer);
        $this->upcomingEnrolledCallFollowUpsTotal = $worklist->upcomingEnrolledCallFollowUpsCount($viewer);
        $this->dueEnrolledVisitsTotal = $worklist->dueEnrolledVisitsCount($viewer);
        $this->upcomingEnrolledVisitsTotal = $worklist->upcomingEnrolledVisitsCount($viewer);
    }

    public static function getNavigationBadge(): ?string
    {
        $viewer = Auth::user();

        if (! $viewer) {
            return null;
        }

        $count = app(FollowUpWorklistService::class)->studentDueCount($viewer);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.student-follow-ups-worklist')
                ->viewData(fn (): array => [
                    'dueEnrolledCallFollowUps' => $this->dueEnrolledCallFollowUps,
                    'upcomingEnrolledCallFollowUps' => $this->upcomingEnrolledCallFollowUps,
                    'dueEnrolledVisits' => $this->dueEnrolledVisits,
                    'upcomingEnrolledVisits' => $this->upcomingEnrolledVisits,
                    'dueEnrolledCallFollowUpsTotal' => $this->dueEnrolledCallFollowUpsTotal,
                    'upcomingEnrolledCallFollowUpsTotal' => $this->upcomingEnrolledCallFollowUpsTotal,
                    'dueEnrolledVisitsTotal' => $this->dueEnrolledVisitsTotal,
                    'upcomingEnrolledVisitsTotal' => $this->upcomingEnrolledVisitsTotal,
                    'listLimit' => FollowUpWorklistService::LIST_LIMIT,
                    'worklist' => app(FollowUpWorklistService::class),
                    'canViewAllFollowUps' => Auth::user()
                        ? app(FollowUpWorklistService::class)->canViewAllStudentFollowUps(Auth::user())
                        : false,
                ]),
        ]);
    }
}
