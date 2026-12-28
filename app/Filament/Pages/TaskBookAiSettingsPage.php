<?php

namespace App\Filament\Pages;

use App\Enums\RoleName;
use App\Models\AiUsageLog;
use App\Services\AskCrmGeminiService;
use App\Support\CrmNavigation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use UnitEnum;

class TaskBookAiSettingsPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $navigationLabel = 'TaskBook AI Usage';

    protected static ?string $title = 'TaskBook AI — Settings & Usage';

    protected static ?string $slug = 'taskbook-ai-settings';

    protected static ?int $navigationSort = 90;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_SETTINGS;

    protected string $view = 'filament.pages.taskbook-ai-settings';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function summaryData(): array
    {
        $gemini = app(AskCrmGeminiService::class);
        $tableExists = Schema::hasTable('ai_usage_logs');

        $emptyPeriod = [
            'requests' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
            'cost_usd' => 0.0,
            'cost_inr' => 0.0,
        ];

        $today = $emptyPeriod;
        $month = $emptyPeriod;
        $allTime = $emptyPeriod;
        $recentLogs = new Collection;

        if ($tableExists) {
            $today = $this->aggregatePeriod(AiUsageLog::query()->whereDate('created_at', today()));
            $month = $this->aggregatePeriod(
                AiUsageLog::query()
                    ->whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month),
            );
            $allTime = $this->aggregatePeriod(AiUsageLog::query());
            $recentLogs = AiUsageLog::query()->orderByDesc('id')->limit(30)->get();
        }

        return [
            'aiEnabled' => $gemini->isEnabled(),
            'useAiFlag' => (bool) config('ask_crm.use_ai'),
            'hasApiKey' => filled(config('ask_crm.gemini_api_key')),
            'model' => $gemini->resolvedModel(),
            'tableExists' => $tableExists,
            'today' => $today,
            'month' => $month,
            'allTime' => $allTime,
            'recentLogs' => $recentLogs,
        ];
    }

    public function testGeminiConnection(): void
    {
        $apiKey = (string) config('ask_crm.gemini_api_key');
        $model = app(AskCrmGeminiService::class)->resolvedModel();

        if ($apiKey === '') {
            Notification::make()
                ->title('GEMINI_API_KEY is missing')
                ->body('Add GEMINI_API_KEY and ASK_CRM_USE_AI=true in your server .env file, then run php artisan config:clear.')
                ->warning()
                ->send();

            return;
        }

        try {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent';
            $curlOptions = (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4'))
                ? ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]]
                : [];

            $response = Http::timeout(20)
                ->withOptions($curlOptions)
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($url, [
                    'contents' => [['parts' => [['text' => 'Reply with OK']]]],
                ]);

            if ($response->successful()) {
                Notification::make()
                    ->title('Gemini connected successfully')
                    ->body("Model {$model} responded normally.")
                    ->success()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Gemini returned HTTP '.$response->status())
                ->body((string) data_get($response->json(), 'error.message', 'Check your API key or quota in Google AI Studio.'))
                ->danger()
                ->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title('Connection failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<AiUsageLog>  $query
     * @return array{requests: int, input_tokens: int, output_tokens: int, total_tokens: int, cost_usd: float, cost_inr: float}
     */
    protected function aggregatePeriod($query): array
    {
        $row = $query->selectRaw('
            COUNT(*) as requests,
            COALESCE(SUM(input_tokens), 0) as input_tokens,
            COALESCE(SUM(output_tokens), 0) as output_tokens,
            COALESCE(SUM(total_tokens), 0) as total_tokens,
            COALESCE(SUM(estimated_cost_usd), 0) as cost_usd,
            COALESCE(SUM(estimated_cost_inr), 0) as cost_inr
        ')->first();

        return [
            'requests' => (int) ($row->requests ?? 0),
            'input_tokens' => (int) ($row->input_tokens ?? 0),
            'output_tokens' => (int) ($row->output_tokens ?? 0),
            'total_tokens' => (int) ($row->total_tokens ?? 0),
            'cost_usd' => (float) ($row->cost_usd ?? 0),
            'cost_inr' => (float) ($row->cost_inr ?? 0),
        ];
    }
}
