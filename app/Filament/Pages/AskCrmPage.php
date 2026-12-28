<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Services\AskCrmService;
use App\Services\AskCrmSessionService;
use App\Support\CrmNavigation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class AskCrmPage extends Page
{
    use RequiresCrmPermission;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::StudentsView;
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'TaskBook AI';

    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $title = 'TaskBook AI';

    protected static ?string $slug = 'ask-crm';

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_STUDENTS;

    protected string $view = 'filament.pages.ask-crm';

    public string $message = '';

    public ?int $lastStudentId = null;

    public ?string $lastStudentName = null;

    public string $roleBadge = 'Staff Mode';

    /**
     * @var list<string>
     */
    public array $suggestions = [];

    /**
     * @var list<array{role: string, text: string}>
     */
    public array $messages = [];

    public function getSubheading(): ?string
    {
        return 'Ask about attendance, fees, or homework using student names from your CRM.';
    }

    public function mount(AskCrmSessionService $session, AskCrmService $askCrm): void
    {
        $user = Auth::user();
        $persona = $user ? $askCrm->rolePersona($user) : [
            'badge' => 'Staff Mode',
            'greeting' => $session->defaultMessages()[0]['text'] ?? '',
            'starter_chips' => ['Tell me about my tasks', 'Batch attendance summary', 'Pending homework today'],
        ];

        $this->roleBadge = $persona['badge'];
        $this->suggestions = $persona['starter_chips'];

        if (! $session->isActive()) {
            $this->messages = [['role' => 'assistant', 'text' => $persona['greeting']]];

            return;
        }

        $data = $session->load();

        $this->messages = is_array($data['messages'] ?? null) && $data['messages'] !== []
            ? $data['messages']
            : [['role' => 'assistant', 'text' => $persona['greeting']]];
        $this->lastStudentId = isset($data['last_student_id']) ? (int) $data['last_student_id'] : null;
        $this->lastStudentName = is_string($data['last_student_name'] ?? null)
            ? $data['last_student_name']
            : null;
    }

    public function endChat(AskCrmSessionService $session): void
    {
        $session->clear();
        $this->messages = $session->defaultMessages();
        $this->lastStudentId = null;
        $this->lastStudentName = null;
        $this->message = '';

        Notification::make()->title('Chat ended')->body('TaskBook AI session cleared.')->success()->send();
    }

    public function clearStudentContext(AskCrmSessionService $session, AskCrmService $askCrm): void
    {
        $this->lastStudentId = null;
        $this->lastStudentName = null;
        $session->clearStudentContext();

        $user = Auth::user();
        $this->suggestions = $user ? $askCrm->rolePersona($user)['starter_chips'] : [];

        $this->messages[] = [
            'role' => 'assistant',
            'text' => 'Student context cleared. Ask about someone else — include their name in your question.',
        ];

        $session->save($this->messages, null, null);

        Notification::make()->title('New student')->body('Previous student context cleared.')->success()->send();
    }

    public function clearChat(AskCrmSessionService $session, AskCrmService $askCrm): void
    {
        $user = Auth::user();
        $persona = $user ? $askCrm->rolePersona($user) : null;
        $this->messages = $persona
            ? [['role' => 'assistant', 'text' => $persona['greeting']]]
            : $session->defaultMessages();
        $this->suggestions = $persona['starter_chips'] ?? [];
        $this->lastStudentId = null;
        $this->lastStudentName = null;
        $this->message = '';
        $session->save($this->messages, null, null);

        Notification::make()->title('Chat cleared')->body('Started a fresh TaskBook AI conversation.')->success()->send();
    }

    public function send(AskCrmService $askCrm, AskCrmSessionService $session): void
    {
        $question = trim($this->message);

        if ($question === '') {
            Notification::make()->title('Type a question first')->warning()->send();

            return;
        }

        $user = Auth::user();

        if (! $user) {
            return;
        }

        $this->messages[] = [
            'role' => 'user',
            'text' => $question,
        ];
        $this->message = '';

        $history = array_slice($this->messages, -12);

        $result = $askCrm->ask($user, $question, $history, $this->lastStudentId);

        $this->messages[] = [
            'role' => 'assistant',
            'text' => $result['reply'],
        ];

        if ($result['clear_context'] ?? false) {
            $this->lastStudentId = null;
            $this->lastStudentName = null;
        } elseif (filled($result['student_id'] ?? null)) {
            $this->lastStudentId = (int) $result['student_id'];
            $this->lastStudentName = $result['student_name'] ?? $this->lastStudentName;
        }

        if (! empty($result['suggestions']) && is_array($result['suggestions'])) {
            $this->suggestions = array_values($result['suggestions']);
        } elseif ($this->lastStudentId === null) {
            $this->suggestions = $askCrm->rolePersona($user)['starter_chips'];
        }

        if (count($this->messages) > 40) {
            $this->messages = array_values(array_slice($this->messages, -40));
        }

        $session->save($this->messages, $this->lastStudentId, $this->lastStudentName);
    }

    public function askExample(string $question, AskCrmService $askCrm, AskCrmSessionService $session): void
    {
        $this->message = $question;
        $this->send($askCrm, $session);
    }
}
