@php($record = $getRecord())
@if ($record)
    @livewire(\App\Livewire\WhatsAppButtonClicksPanel::class, ['metaTemplateId' => $record->id], key('template-clicks-'.$record->id))
@endif
