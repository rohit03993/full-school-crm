<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppContactKind;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Models\Student;
use App\Services\MetaWhatsAppConversationService;
use App\Services\StudentWhatsAppThreadService;
use App\Services\WhatsAppInboxContactResolver;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\MetaWhatsAppConversation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View as ViewContract;
use Livewire\Attributes\On;
use UnitEnum;

class WhatsAppInboxPage extends Page
{
    use RequiresCrmPermission;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::WhatsappInbox;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::WhatsApp;
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 12;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::whatsAppInbox();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::whatsAppInbox();
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getHeader(): ?ViewContract
    {
        return view('filament.pages.partials.student-profile-no-page-header');
    }

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_META_WHATSAPP;

    public string $search = '';

    public ?int $selectedStudentId = null;

    public ?string $selectedPhone = null;

    /** @var list<array<string, mixed>> */
    public array $conversations = [];

    public int $chatLimit = 60;

    public bool $hasMoreConversations = false;

    /**
     * @var array{total?: int, pending?: int, failed?: int, lead_statuses?: array<string, int>}
     */
    public array $summaryCounts = [];

    public bool $inboxLoaded = false;

    /** @var 'all'|'pending'|'failed' */
    public string $listFilter = 'all';

    public string $leadStatusFilter = '';

    public ?string $inboxChangeStamp = null;

    public bool $composerLocked = false;

    public function mount(): void
    {
        $this->loadInbox();

        $studentId = request()->query('student');

        if (! is_numeric($studentId)) {
            $phone = trim((string) request()->query('phone', ''));

            if ($phone !== '') {
                $this->selectConversation($phone);
            }

            return;
        }

        $student = Student::query()->find((int) $studentId);

        if ($student) {
            $this->selectConversation(
                app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage((string) $student->mobile)
                    ?: (string) $student->id,
                $student->id,
            );
        }
    }

    public function updatedSearch(): void
    {
        $this->chatLimit = 60;
        $this->loadInbox();
    }

    public function loadMoreChats(): void
    {
        $this->chatLimit = min(2000, $this->chatLimit + 60);
        $this->loadInbox();
    }

    public function setListFilter(string $filter): void
    {
        $next = match ($filter) {
            'pending' => 'pending',
            'failed' => 'failed',
            default => 'all',
        };

        $this->listFilter = ($next !== 'all' && $this->listFilter === $next) ? 'all' : $next;
        $this->leadStatusFilter = '';

        if ($this->hasMoreConversations && $this->listFilter !== 'all') {
            $this->loadInbox();
        }
    }

    /**
     * Null keeps every chat. A lead inbox sets this to the lead tag only.
     */
    protected function contactKind(): ?string
    {
        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function scopedConversations(): array
    {
        $kind = $this->contactKind();

        if ($kind === null) {
            return $this->conversations;
        }

        return array_values(array_filter(
            $this->conversations,
            fn (array $conversation): bool => ($conversation['contact_kind'] ?? '') === $kind,
        ));
    }

    public function visibleConversations(): array
    {
        $conversations = $this->scopedConversations();

        if ($this->listFilter === 'pending') {
            $conversations = array_values(array_filter(
                $conversations,
                fn (array $conversation): bool => (bool) ($conversation['needs_reply'] ?? false),
            ));
        } elseif ($this->listFilter === 'failed') {
            $conversations = array_values(array_filter(
                $conversations,
                fn (array $conversation): bool => (bool) ($conversation['last_send_failed'] ?? false),
            ));
        }

        if ($this->leadStatusFilter !== '') {
            $status = $this->leadStatusFilter;
            $conversations = array_values(array_filter(
                $conversations,
                fn (array $conversation): bool => ($conversation['lead_status'] ?? '') === $status,
            ));
        }

        return $conversations;
    }

    public function setLeadStatusFilter(string $filter): void
    {
        $allowed = array_column(VisitStatus::cases(), 'value');
        $next = in_array($filter, $allowed, true) ? $filter : '';

        $this->leadStatusFilter = ($next !== '' && $this->leadStatusFilter === $next) ? '' : $next;
        $this->listFilter = 'all';

        if ($this->hasMoreConversations && $this->leadStatusFilter !== '') {
            $this->loadInbox();
        }
    }

    /**
     * @return array<string, int>
     */
    public function leadStatusCounts(): array
    {
        if (isset($this->summaryCounts['lead_statuses']) && is_array($this->summaryCounts['lead_statuses'])) {
            return $this->summaryCounts['lead_statuses'];
        }

        $counts = [];

        foreach (VisitStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        foreach ($this->scopedConversations() as $conversation) {
            $value = $conversation['lead_status'] ?? null;

            if (is_string($value) && array_key_exists($value, $counts)) {
                $counts[$value]++;
            }
        }

        return $counts;
    }

    public function pendingReplyCount(): int
    {
        if (isset($this->summaryCounts['pending'])) {
            return (int) $this->summaryCounts['pending'];
        }

        return count(array_filter(
            $this->scopedConversations(),
            fn (array $conversation): bool => (bool) ($conversation['needs_reply'] ?? false),
        ));
    }

    public function failedSendCount(): int
    {
        if (isset($this->summaryCounts['failed'])) {
            return (int) $this->summaryCounts['failed'];
        }

        return count(array_filter(
            $this->scopedConversations(),
            fn (array $conversation): bool => (bool) ($conversation['last_send_failed'] ?? false),
        ));
    }

    public function pollInbox(): void
    {
        if ($this->composerLocked) {
            $this->skipRender();

            return;
        }

        $stamp = app(MetaWhatsAppConversationService::class)->inboxChangeStamp();

        if ($stamp === $this->inboxChangeStamp) {
            $this->skipRender();

            return;
        }

        $this->loadInbox();
    }

    public function loadInbox(): void
    {
        $this->inboxLoaded = true;

        try {
            $service = app(MetaWhatsAppConversationService::class);
            $hasActiveFilter = filled(trim($this->search)) || $this->listFilter !== 'all' || $this->leadStatusFilter !== '';
            $fetchCount = $hasActiveFilter
                ? max(500, $this->chatLimit)
                : $this->chatLimit;

            $fetched = $service->recentConversations($this->search, $fetchCount + 1);
            $this->hasMoreConversations = $fetched->count() > $fetchCount && $fetchCount < 2000;
            $this->conversations = $fetched
                ->take($fetchCount)
                ->map(fn (MetaWhatsAppConversation $conversation): array => $conversation->toArray())
                ->values()
                ->all();

            $newStamp = $service->inboxChangeStamp();
            if ($this->summaryCounts === [] || $newStamp !== $this->inboxChangeStamp) {
                $this->summaryCounts = $service->inboxSummaryCounts($this->contactKind());
            }
            $this->inboxChangeStamp = $newStamp;
        } catch (\Throwable $exception) {
            report($exception);
            $this->conversations = [];
            $this->hasMoreConversations = false;
            $this->summaryCounts = [];
        }

        $this->afterInboxLoaded();
    }

    protected function afterInboxLoaded(): void
    {
    }

    public function selectConversation(string $phone, ?int $studentId = null): void
    {
        if (! $this->conversationIsAllowed($phone, $studentId)) {
            Notification::make()
                ->title('This chat is not a lead')
                ->body('Open the main WhatsApp inbox for student and staff chats.')
                ->warning()
                ->send();

            return;
        }

        try {
            $thread = app(StudentWhatsAppThreadService::class);
            $normalized = $thread->normalizePhoneForStorage($phone);

            if ($normalized === '' && $studentId) {
                $student = Student::query()->find($studentId);
                $normalized = $student
                    ? $thread->normalizePhoneForStorage((string) $student->mobile)
                    : '';
            }

            $this->selectedPhone = $normalized !== '' ? $normalized : null;
            $student = $studentId
                ? Student::query()->find($studentId)
                : ($this->selectedPhone ? $thread->findStudentByPhone($this->selectedPhone) : null);
            $this->selectedStudentId = $student?->id;
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Could not open chat')
                ->body('Please refresh the page. If this continues, run migrations on the server.')
                ->danger()
                ->send();
        }
    }

    public function clearConversation(): void
    {
        $this->selectedPhone = null;
        $this->selectedStudentId = null;
        $this->composerLocked = false;
        $this->loadInbox();
    }

    #[On('whatsapp-chat-opened')]
    public function rememberOpenChat(?string $phone = null, mixed $studentId = null): void
    {
        $this->selectedPhone = filled($phone) ? $phone : null;
        $this->selectedStudentId = is_numeric($studentId) ? (int) $studentId : null;
        $this->skipRender();
    }

    #[On('whatsapp-chat-closed')]
    public function rememberClosedChat(): void
    {
        $this->selectedPhone = null;
        $this->selectedStudentId = null;
        $this->composerLocked = false;
        $this->skipRender();
    }

    #[On('whatsapp-composer-lock')]
    public function rememberComposerLock(bool $locked = false): void
    {
        $this->composerLocked = $locked;
        $this->skipRender();
    }

    #[On('whatsapp-inbox-refresh-list')]
    public function refreshInboxList(): void
    {
        $this->loadInbox();
    }

    #[On('whatsapp-inbox-mark-seen')]
    public function markConversationSeenInList(string $phone = ''): void
    {
        if ($phone === '') {
            $this->skipRender();

            return;
        }

        $userName = trim((string) (auth()->user()?->name ?? ''));
        $label = $userName !== '' ? 'Seen by '.$userName.' · '.now()->format('d M, g:i A') : '';

        $wasPending = false;
        $this->conversations = array_map(function (array $conversation) use ($phone, $label, &$wasPending): array {
            if (($conversation['phone'] ?? '') !== $phone) {
                return $conversation;
            }

            if ((bool) ($conversation['needs_reply'] ?? false)) {
                $wasPending = true;
            }
            $conversation['needs_reply'] = false;

            if ($label !== '') {
                $seenBy = is_array($conversation['seen_by'] ?? null) ? $conversation['seen_by'] : [];
                $userPrefix = explode(' · ', $label)[0];
                $seenBy = array_values(array_filter(
                    $seenBy,
                    fn (array $entry): bool => ! str_starts_with((string) ($entry['label'] ?? ''), $userPrefix),
                ));
                array_unshift($seenBy, ['label' => $label]);
                $conversation['seen_by'] = $seenBy;
            }

            return $conversation;
        }, $this->conversations);

        if ($wasPending && isset($this->summaryCounts['pending']) && $this->summaryCounts['pending'] > 0) {
            $this->summaryCounts['pending']--;
        }
    }

    protected function conversationIsAllowed(string $phone, ?int $studentId): bool
    {
        $kind = $this->contactKind();

        if ($kind === null) {
            return true;
        }

        if ($studentId) {
            $student = Student::query()->find($studentId);

            return $student !== null && $this->studentMatchesKind($student, $kind);
        }

        return app(WhatsAppInboxContactResolver::class)->resolve($phone)->kind->value === $kind;
    }

    protected function studentMatchesKind(Student $student, string $kind): bool
    {
        $status = $student->status instanceof StudentStatus
            ? $student->status
            : StudentStatus::tryFrom((string) $student->status);

        return match ($kind) {
            WhatsAppContactKind::Lead->value => $status === StudentStatus::Enquiry,
            WhatsAppContactKind::Student->value => $status !== StudentStatus::Enquiry,
            default => false,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.whatsapp-inbox')
                ->viewData(fn (): array => [
                    'search' => $this->search,
                    'inboxLoaded' => $this->inboxLoaded,
                    'listFilter' => $this->listFilter,
                    'pendingReplyCount' => $this->pendingReplyCount(),
                    'failedSendCount' => $this->failedSendCount(),
                    'totalConversationCount' => isset($this->summaryCounts['total'])
                        ? (int) $this->summaryCounts['total']
                        : count($this->scopedConversations()),
                    'leadsOnly' => $this->contactKind() === WhatsAppContactKind::Lead->value,
                    'leadStatusFilter' => $this->leadStatusFilter,
                    'leadStatusCounts' => $this->contactKind() === WhatsAppContactKind::Lead->value
                        ? $this->leadStatusCounts()
                        : [],
                    'conversations' => $this->visibleConversations(),
                    'hasMoreConversations' => $this->hasMoreConversations,
                    'selectedStudentId' => $this->selectedStudentId,
                    'selectedPhone' => $this->selectedPhone,
                ]),
        ]);
    }
}
