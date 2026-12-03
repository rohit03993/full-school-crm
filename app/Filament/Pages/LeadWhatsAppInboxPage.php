<?php

namespace App\Filament\Pages;

use App\Enums\WhatsAppContactKind;
use App\Support\CrmNavigation;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class LeadWhatsAppInboxPage extends WhatsAppInboxPage
{
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'lead-whatsapp-inbox';

    protected static ?int $navigationSort = 23;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    protected function contactKind(): ?string
    {
        return WhatsAppContactKind::Lead->value;
    }

    public static function getNavigationLabel(): string
    {
        return 'WhatsApp inbox';
    }

    public function getTitle(): string
    {
        return 'WhatsApp inbox';
    }
}
