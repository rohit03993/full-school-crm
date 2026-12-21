<?php

use App\Enums\LeadSource;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('enquiries') || ! Schema::hasTable('students') || ! Schema::hasTable('visits')) {
            return;
        }

        // Safely backfill existing untouched non-walk-in leads that defaulted to "interested"
        // before the "not_called" pre-call status existed. Never touches called, visited,
        // walk-in, or enrolled records.
        Enquiry::query()
            ->activeLeads()
            ->where('latest_visit_status', VisitStatus::Interested->value)
            ->where('lead_source', '!=', LeadSource::WalkIn->value)
            ->whereHas('student', function (Builder $student): void {
                $student->where('total_calls', 0)
                    ->whereDoesntHave('calls')
                    ->whereDoesntHave('visits', fn (Builder $v): Builder => $v->realCampusVisits());
            })
            ->chunkById(500, function ($enquiries): void {
                $ids = $enquiries->pluck('id')->all();

                if ($ids !== []) {
                    Enquiry::query()
                        ->whereIn('id', $ids)
                        ->update(['latest_visit_status' => VisitStatus::NotCalled->value]);
                }
            });
    }

    public function down(): void
    {
        // Non-destructive data backfill: do not revert statuses once staff begin calling.
    }
};
