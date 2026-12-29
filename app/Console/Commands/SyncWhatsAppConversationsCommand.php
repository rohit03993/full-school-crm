<?php

namespace App\Console\Commands;

use App\Services\WhatsAppConversationIndexService;
use Illuminate\Console\Command;

class SyncWhatsAppConversationsCommand extends Command
{
    protected $signature = 'whatsapp:sync-conversations';

    protected $description = 'Backfill or rebuild the indexed whatsapp_conversations table for fast 100k+ inbox queries.';

    public function handle(WhatsAppConversationIndexService $index): int
    {
        $count = $index->syncAllChunked();

        $this->info("Synced {$count} WhatsApp conversations into whatsapp_conversations.");

        return self::SUCCESS;
    }
}
