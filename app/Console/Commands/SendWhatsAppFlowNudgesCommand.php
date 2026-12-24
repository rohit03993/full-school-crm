<?php

namespace App\Console\Commands;

use App\Services\WhatsAppChatPathService;
use Illuminate\Console\Command;

class SendWhatsAppFlowNudgesCommand extends Command
{
    protected $signature = 'whatsapp:send-flow-nudges';

    protected $description = 'Send a 1-time reminder to leads who stopped mid-way in an enabled WhatsApp flow.';

    public function handle(WhatsAppChatPathService $chatPath): int
    {
        $sent = $chatPath->sendDropOffNudges();
        $this->info("Sent {$sent} WhatsApp flow drop-off nudge(s).");

        return self::SUCCESS;
    }
}
