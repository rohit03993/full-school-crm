<?php

namespace App\Livewire;

use App\Models\WhatsAppTemplateButtonClick;
use App\Services\WhatsAppTemplateButtonClickService;
use App\Support\CrmAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WhatsAppButtonClicksPanel extends Component
{
    public ?int $metaTemplateId = null;

    public ?int $campaignId = null;

    public string $buttonFilter = 'all';

    public string $search = '';

    public function setButtonFilter(string $label): void
    {
        $this->buttonFilter = $label;
    }

    public function exportCsv(): StreamedResponse
    {
        $canSeeMobile = CrmAccess::canViewStudentMobile(Auth::user());
        $clicks = $this->filteredQuery()
            ->with(['student:id,name', 'campaign:id,name'])
            ->orderByDesc('clicked_at')
            ->limit(5000)
            ->get();

        $filename = 'whatsapp-button-clicks-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($clicks, $canSeeMobile): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Name', 'Mobile', 'Button Clicked', 'Template', 'Campaign', 'Clicked At']);

            foreach ($clicks as $click) {
                fputcsv($out, [
                    $click->student?->name ?? 'Unknown',
                    $canSeeMobile ? $click->phone : 'Hidden',
                    $click->button_text,
                    $click->template_name,
                    $click->campaign?->name ?? '',
                    $click->clicked_at?->format('Y-m-d H:i:s') ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render(): View
    {
        $service = app(WhatsAppTemplateButtonClickService::class);
        $summary = $service->summary($this->metaTemplateId, $this->campaignId);

        $clicks = $this->filteredQuery()
            ->with(['student:id,name,is_enrolled', 'campaign:id,name'])
            ->orderByDesc('clicked_at')
            ->limit(100)
            ->get();

        return view('livewire.whatsapp-button-clicks-panel', [
            'summary' => $summary,
            'clicks' => $clicks,
            'canSeeMobile' => CrmAccess::canViewStudentMobile(Auth::user()),
        ]);
    }

    protected function filteredQuery(): Builder
    {
        $query = app(WhatsAppTemplateButtonClickService::class)
            ->scopedQuery($this->metaTemplateId, $this->campaignId);

        if ($this->buttonFilter !== 'all' && $this->buttonFilter !== '') {
            $query->where('button_text', $this->buttonFilter);
        }

        $term = trim($this->search);
        if ($term !== '') {
            $canSeeMobile = CrmAccess::canViewStudentMobile(Auth::user());
            $query->where(function (Builder $q) use ($term, $canSeeMobile): void {
                $q->whereHas('student', fn (Builder $sq) => $sq->where('name', 'like', "%{$term}%"));
                if ($canSeeMobile) {
                    $q->orWhere('phone', 'like', "%{$term}%");
                }
            });
        }

        return $query;
    }
}
