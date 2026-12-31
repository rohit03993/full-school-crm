<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\Enquiry;
use App\Models\User;
use App\Services\LeadsCallingDashboardService;
use App\Services\WebPushService;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;

class EscalateStaleLeadsCommand extends Command
{
    protected $signature = 'crm:escalate-stale-leads';

    protected $description = 'Notify managers/super admins about unassigned (>30m) or untouched (>24h) leads';

    public function handle(LeadsCallingDashboardService $dashboard, WebPushService $push): int
    {
        $unassignedStale = Enquiry::query()
            ->openPipelineLeads()
            ->whereNull('calling_assigned_at')
            ->where('created_at', '<=', now()->subMinutes(30))
            ->count();

        $sla = $dashboard->slaSummary();
        $untouched = (int) ($sla['untouched_total'] ?? 0);

        if ($unassignedStale === 0 && $untouched === 0) {
            return self::SUCCESS;
        }

        $parts = array_filter([
            $unassignedStale > 0 ? "{$unassignedStale} unassigned (>30m)" : null,
            $untouched > 0 ? "{$untouched} assigned untouched (>24h)" : null,
        ]);

        $summary = implode(' · ', $parts);

        $managers = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', RoleName::SuperAdmin->value))
            ->get();

        foreach ($managers as $manager) {
            Notification::make()
                ->title('Lead SLA alert')
                ->body($summary)
                ->warning()
                ->sendToDatabase($manager);

            try {
                $push->sendToUser($manager, [
                    'title' => 'Lead SLA alert',
                    'body' => $summary,
                    'url' => url('/admin/leads-calling-dashboard'),
                    'tag' => 'lead-sla-alert',
                ]);
            } catch (\Throwable) {
                // Non-fatal
            }
        }

        $this->info("Escalated SLA alert ({$summary}) to {$managers->count()} manager(s).");

        return self::SUCCESS;
    }
}
