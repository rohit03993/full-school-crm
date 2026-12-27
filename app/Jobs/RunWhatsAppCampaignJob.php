<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;

class RunWhatsAppCampaignJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 3;

    public int $uniqueFor = 960;

    /** @var list<int> */
    public array $backoff = [60, 180, 300];

    public function __construct(
        public int $campaignId,
    ) {}

    public function uniqueId(): string
    {
        return 'whatsapp-campaign:'.$this->campaignId;
    }

    public function handle(): void
    {
        $exitCode = Artisan::call('whatsapp:run-campaign', ['campaign' => $this->campaignId]);

        if ($exitCode !== 0) {
            throw new \RuntimeException('WhatsApp campaign #'.$this->campaignId.' failed with exit code '.$exitCode.'.');
        }
    }
}
