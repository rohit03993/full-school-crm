@if (\App\Livewire\AskCrmChatWidget::canView() && ! request()->routeIs('filament.admin.pages.ask-crm'))
    @livewire(\App\Livewire\AskCrmChatWidget::class)
@endif
