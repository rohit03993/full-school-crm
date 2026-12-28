<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiUsageLogger
{
    public const INPUT_USD_PER_MILLION = 0.15;

    public const OUTPUT_USD_PER_MILLION = 0.60;

    public const INR_PER_USD = 85.0;

    /**
     * @param  array<string, mixed>  $usageMetadata
     */
    public function recordFromGeminiResponse(
        array $usageMetadata,
        string $model,
        string $operation,
        ?User $user = null,
        ?Student $student = null,
        ?string $question = null,
    ): void {
        if (! Schema::hasTable('ai_usage_logs')) {
            return;
        }

        $input = max(0, (int) ($usageMetadata['promptTokenCount'] ?? 0));
        $output = max(0, (int) ($usageMetadata['candidatesTokenCount'] ?? 0));
        $total = max($input + $output, (int) ($usageMetadata['totalTokenCount'] ?? 0));

        if ($total === 0) {
            return;
        }

        $costUsd = ($input / 1_000_000) * self::INPUT_USD_PER_MILLION
            + ($output / 1_000_000) * self::OUTPUT_USD_PER_MILLION;
        $costInr = $costUsd * self::INR_PER_USD;

        try {
            AiUsageLog::query()->create([
                'actor_type' => $user ? 'staff' : 'parent',
                'user_id' => $user?->id,
                'student_id' => $student?->id,
                'actor_label' => $user?->name ?? $student?->name ?? 'System',
                'model' => $model,
                'operation' => $operation,
                'input_tokens' => $input,
                'output_tokens' => $output,
                'total_tokens' => $total,
                'estimated_cost_usd' => round($costUsd, 6),
                'estimated_cost_inr' => round($costInr, 4),
                'question_preview' => filled($question) ? Str::limit(trim((string) $question), 160) : null,
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
