<?php

namespace App\Services;

use App\Enums\AskCrmIntent;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AskCrmGeminiService
{
    public function isEnabled(): bool
    {
        return (bool) config('ask_crm.use_ai')
            && filled(config('ask_crm.gemini_api_key'));
    }

    /**
     * Parse intent + student from a turn, using chat history and last student context.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{intent: AskCrmIntent, student_name: ?string, use_context_student: bool}|null
     */
    public function parseQuestion(
        string $question,
        array $history = [],
        ?int $contextStudentId = null,
        ?string $contextStudentName = null,
    ): ?array {
        if (! $this->isEnabled()) {
            return null;
        }

        $prompt = $this->systemPromptForParse($contextStudentId, $contextStudentName)
            ."\n\nConversation so far:\n".$this->formatHistory($history)
            ."\n\nLatest user message: ".$question;

        $decoded = $this->requestJson($prompt);

        if ($decoded === null) {
            return null;
        }

        $intent = $this->mapIntent($decoded['intent'] ?? null);

        if ($intent === null) {
            return null;
        }

        $studentName = $decoded['student_name'] ?? null;
        $studentName = is_string($studentName) ? trim($studentName) : null;

        if ($studentName === '') {
            $studentName = null;
        }

        return [
            'intent' => $intent,
            'student_name' => $studentName,
            'use_context_student' => (bool) ($decoded['use_context_student'] ?? false),
        ];
    }

    /**
     * Compose a natural reply strictly from CRM snapshot data.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @param  array<string, mixed>  $snapshot
     */
    public function composeReply(string $question, array $history, array $snapshot): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $dataJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (! is_string($dataJson)) {
            return null;
        }

        $prompt = <<<'PROMPT'
You are TaskBook AI — a friendly assistant for school staff inside their CRM admin panel.

The CRM data JSON mirrors the student profile page tabs: overview, visits, calls, cases, messages, documents, fees, receipts, attendance, homework, exams.

Rules:
- Answer ONLY using the CRM data JSON below. Never invent numbers, names, or statuses.
- Be conversational and clear. Short paragraphs are fine.
- For follow-ups ("has he done?", "what about 9 Aug?", "last call?", "exam marks?"), use the same student and conversation history.
- Use meta.referenced_date, homework.on_referenced_date, and attendance.on_referenced_date for specific dates.
- For general homework status, use homework.today, homework.this_week, AND homework.recent_checks (latest Not Done may be yesterday).
- Use homework.history_by_date, attendance.recent_days, calls.recent, visits.recent, receipts.recent, exams.activity_types as needed.
- Use fees.installments and fees.installment_count for payment schedule / installment questions (same as Fees tab).
- overview.academic_record has Class 10/12 and graduation percentages (profile Overview tab).
- cases, fees, receipts respect can_view — tell the user if they lack permission.
- If homework is not marked for a date, say clearly there is no record — do not guess Done or Not Done.
- profile_summary.counters shows the same chips as the student profile header.
- Use **bold** sparingly for key facts (status, amounts, dates).
- Do not mention JSON, APIs, or that you are an AI.
PROMPT;

        $prompt .= "\n\nCRM data:\n".$dataJson;
        $prompt .= "\n\nConversation so far:\n".$this->formatHistory($history);
        $prompt .= "\n\nLatest user message: ".$question;
        $prompt .= "\n\nWrite the assistant reply (plain text, no JSON):";

        return $this->requestText($prompt, temperature: 0.35, operation: 'compose_reply', question: $question);
    }

    /**
     * Compose a parent-safe reply strictly from their own registered child's snapshot.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @param  array<string, mixed>  $snapshot
     * @param  list<string>  $registeredChildren
     */
    public function composeParentReply(
        string $question,
        array $history,
        array $snapshot,
        array $registeredChildren = [],
    ): ?string {
        if (! $this->isEnabled()) {
            return null;
        }

        $dataJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (! is_string($dataJson)) {
            return null;
        }

        $childrenList = $registeredChildren !== [] ? implode(', ', $registeredChildren) : 'this student';

        $prompt = <<<PROMPT
You are TaskBook AI — a warm, helpful assistant for parents and students inside their school portal.

Registered child(ren) for this parent mobile: {$childrenList}

Rules:
- Answer ONLY using the student data JSON below. Never invent numbers, dates, marks, or fee amounts.
- You ONLY have access to this family's registered child(ren). If the parent asks about any other student not listed above, politely explain that you can only share details for their registered child(ren).
- Be concise, clear, and polite.
PROMPT;

        $prompt .= "\n\nStudent data:\n".$dataJson;
        $prompt .= "\n\nConversation so far:\n".$this->formatHistory($history);
        $prompt .= "\n\nLatest parent message: ".$question;
        $prompt .= "\n\nWrite the assistant reply (plain text, no JSON):";

        return $this->requestText($prompt, temperature: 0.35, operation: 'parent_reply', question: $question);
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     */
    protected function formatHistory(array $history): string
    {
        $lines = [];

        foreach (array_slice($history, -12) as $item) {
            $role = ($item['role'] ?? '') === 'user' ? 'User' : 'Assistant';
            $text = trim((string) ($item['text'] ?? ''));

            if ($text !== '') {
                $lines[] = $role.': '.$text;
            }
        }

        return $lines === [] ? '(none)' : implode("\n", $lines);
    }

    protected function systemPromptForParse(?int $contextStudentId, ?string $contextStudentName): string
    {
        $context = $contextStudentId
            ? 'Last discussed student: '.($contextStudentName ?? 'ID '.$contextStudentId).' (id '.$contextStudentId.').'
            : 'No student in context yet.';

        return <<<PROMPT
You parse staff questions for a school CRM chatbot. Reply with JSON only.

{$context}

Schema:
{
  "intent": "help" | "my_tasks" | "how_to" | "batch_status" | "attendance_today" | "attendance_month" | "fee_pending" | "homework_week" | "student_profile" | "unknown",
  "student_name": string or null,
  "use_context_student": boolean
}

Rules:
- Use my_tasks for: my tasks, my work, call queue, pending calls, my meetings, my cases, what should I do today, follow-ups due. student_name must be null.
- Use batch_status for: who is absent in Class X, homework not done in my batch, absentees today in a class. student_name must be null.
- Use how_to for: how do I..., how to..., steps to..., CRM process questions. student_name must be null.
- Set use_context_student=true when the user says this student, the same student, for him/her, or asks a follow-up starting with "and ...".
- For follow-ups like "has he done or not?", "what about 9 Aug 2026?", keep the same student and pick homework_week, attendance_today, or student_profile from context.
- Use student_profile for open questions about the student when topic is unclear but they mean the same student.
- Extract student_name only when a NEW person name is mentioned. Never treat words like good, he, done, aug, tasks, work, queue, or dates as a name.
- Strip dates from student_name — never include "9 aug 2026" in student_name.
- Understand English and Hinglish.
PROMPT;
    }

    /**
     * Compose a natural staff-work / how-to reply from CRM staff snapshot.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @param  array<string, mixed>  $snapshot
     */
    public function composeStaffReply(string $question, array $history, array $snapshot): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $dataJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (! is_string($dataJson)) {
            return null;
        }

        $prompt = <<<'PROMPT'
You are TaskBook AI — a friendly staff assistant inside a school CRM admin panel.

You help with:
1) Personal work queues (calls, meetings, cases, follow-ups, exam marks)
2) How-to guidance for using the CRM

Rules:
- Answer ONLY using the CRM data / guide JSON below. Never invent counts or student names.
- Be warm, clear, and practical — like a helpful teammate.
- For my_tasks: summarize counts first, then list a few top items if present.
- Mention useful next steps (open Call queue, My work, etc.) without inventing URLs.
- For how_to: keep steps short and numbered.
- Use **bold** sparingly for key numbers.
- Do not mention JSON, APIs, or that you are an AI.
PROMPT;

        $prompt .= "\n\nCRM staff data:\n".$dataJson;
        $prompt .= "\n\nConversation so far:\n".$this->formatHistory($history);
        $prompt .= "\n\nLatest user message: ".$question;
        $prompt .= "\n\nWrite the assistant reply (plain text, no JSON):";

        return $this->requestText($prompt, temperature: 0.35);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function requestJson(string $prompt): ?array
    {
        $text = $this->requestText($prompt, temperature: 0.1, jsonMode: true);

        if ($text === null) {
            return null;
        }

        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function requestText(
        string $prompt,
        float $temperature = 0.2,
        bool $jsonMode = false,
        string $operation = 'chat',
        ?User $user = null,
        ?Student $student = null,
        ?string $question = null,
    ): ?string {
        $model = $this->resolvedModel();
        $apiKey = (string) config('ask_crm.gemini_api_key');
        $timeout = (int) config('ask_crm.gemini_timeout_seconds', 15);

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent';
        $timeout = max(20, (int) config('ask_crm.gemini_timeout_seconds', 25));

        $generationConfig = ['temperature' => $temperature];

        if ($jsonMode) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        try {
            $response = Http::timeout($timeout)
                ->withOptions($this->curlIpv4Options())
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($url, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => $generationConfig,
                ]);

            if (! $response->successful()) {
                Log::warning('Ask CRM Gemini request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $json = $response->json();

            if (is_array($json['usageMetadata'] ?? null)) {
                app(AiUsageLogger::class)->recordFromGeminiResponse(
                    $json['usageMetadata'],
                    $model,
                    $operation,
                    $user,
                    $student,
                    $question,
                );
            }

            $text = data_get($json, 'candidates.0.content.parts.0.text');

            if (! is_string($text) || trim($text) === '') {
                return null;
            }

            return trim($text);
        } catch (\Throwable $exception) {
            Log::warning('Ask CRM Gemini error', [
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Native Gemini Function Calling agent loop (up to 4 tool hops).
     *
     * @param  list<array{role: string, text: string}>  $history
     * @param  list<array<string, mixed>>  $toolDeclarations
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     */
    public function runWithTools(
        string $systemPrompt,
        string $question,
        array $history,
        array $toolDeclarations,
        callable $toolExecutor,
        ?User $user = null,
        ?Student $student = null,
    ): ?string {
        if (! $this->isEnabled() || $toolDeclarations === []) {
            return null;
        }

        $model = $this->resolvedModel();
        $apiKey = (string) config('ask_crm.gemini_api_key');
        $timeout = max(20, (int) config('ask_crm.gemini_timeout_seconds', 25));
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent';

        $contents = [];
        foreach (array_slice($history, -8) as $item) {
            $text = trim((string) ($item['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $contents[] = [
                'role' => ($item['role'] ?? '') === 'user' ? 'user' : 'model',
                'parts' => [['text' => $text]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $question]],
        ];

        for ($hop = 0; $hop < 4; $hop++) {
            try {
                $response = Http::timeout($timeout)
                    ->withOptions($this->curlIpv4Options())
                    ->acceptJson()
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($url, [
                        'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                        'contents' => $contents,
                        'tools' => [['functionDeclarations' => $toolDeclarations]],
                        'generationConfig' => ['temperature' => 0.25],
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $json = $response->json();

                if (is_array($json['usageMetadata'] ?? null)) {
                    app(AiUsageLogger::class)->recordFromGeminiResponse(
                        $json['usageMetadata'],
                        $model,
                        'tool_agent',
                        $user,
                        $student,
                        $hop === 0 ? $question : null,
                    );
                }

                $parts = data_get($json, 'candidates.0.content.parts', []);
                if (! is_array($parts) || $parts === []) {
                    return null;
                }

                $functionCalls = array_values(array_filter(
                    $parts,
                    fn (mixed $part): bool => is_array($part) && isset($part['functionCall']['name']),
                ));

                if ($functionCalls === []) {
                    $text = collect($parts)
                        ->pluck('text')
                        ->filter(fn ($t): bool => is_string($t) && trim($t) !== '')
                        ->implode("\n");

                    return trim($text) !== '' ? trim($text) : null;
                }

                $contents[] = ['role' => 'model', 'parts' => $parts];
                $responseParts = [];

                foreach ($functionCalls as $call) {
                    $fnName = (string) $call['functionCall']['name'];
                    $fnArgs = is_array($call['functionCall']['args'] ?? null) ? $call['functionCall']['args'] : [];
                    $toolResult = $toolExecutor($fnName, $fnArgs);

                    $responseParts[] = [
                        'functionResponse' => [
                            'name' => $fnName,
                            'response' => ['result' => $toolResult],
                        ],
                    ];
                }

                $contents[] = ['role' => 'user', 'parts' => $responseParts];
            } catch (\Throwable $exception) {
                Log::warning('TaskBook AI tool loop failed', ['message' => $exception->getMessage()]);

                return null;
            }
        }

        return null;
    }

    /**
     * Force IPv4 when ext-curl is available to avoid 10s IPv6 hang on VPS hosts.
     *
     * @return array<string, mixed>
     */
    protected function curlIpv4Options(): array
    {
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            return ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]];
        }

        return [];
    }

    public function resolvedModel(): string
    {
        $model = trim((string) config('ask_crm.gemini_model', 'gemini-3.5-flash-lite'));

        if ($model === '' || in_array($model, ['gemini-1.5-flash', 'gemini-2.0-flash', 'gemini-2.0-flash-exp', 'gemini-2.5-flash', 'gemini-3.8-flash'], true)) {
            return 'gemini-3.5-flash-lite';
        }

        return $model;
    }

    protected function mapIntent(mixed $value): ?AskCrmIntent
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return match ($value) {
            'help' => AskCrmIntent::Help,
            'my_tasks' => AskCrmIntent::MyTasks,
            'how_to' => AskCrmIntent::HowTo,
            'batch_status' => AskCrmIntent::BatchStatus,
            'attendance_today' => AskCrmIntent::AttendanceToday,
            'attendance_month' => AskCrmIntent::AttendanceMonth,
            'fee_pending' => AskCrmIntent::FeePending,
            'homework_week' => AskCrmIntent::HomeworkWeek,
            'student_profile' => AskCrmIntent::StudentProfile,
            'unknown' => AskCrmIntent::Unknown,
            default => null,
        };
    }
}
