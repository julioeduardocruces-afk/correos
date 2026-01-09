<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Jobs\ProcessCampaignQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ActivateScheduledCampaigns
 *
 * Comando para activar campañas programadas cuando llega su hora.
 * Debe ejecutarse como cron cada minuto.
 */
class ActivateScheduledCampaigns extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'campaigns:activate-scheduled';

    /**
     * The console command description.
     */
    protected $description = 'Activate scheduled campaigns when their time comes';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Checking for scheduled campaigns...');

        // Obtener campañas programadas que deben activarse
        $campaigns = Campaign::readyToSend()->get();

        if ($campaigns->isEmpty()) {
            $this->info('No scheduled campaigns ready to send');
            return 0;
        }

        foreach ($campaigns as $campaign) {
            $this->info("Activating campaign: {$campaign->name} (ID: {$campaign->id})");

            try {
                // Cambiar estado a sending
                $campaign->startSending();
                $campaign->addToProcessingLog('Campaign activated by scheduler');

                // Despachar job de procesamiento
                ProcessCampaignQueue::dispatch($campaign);

                Log::info('Scheduled campaign activated', [
                    'campaign_id' => $campaign->id,
                    'campaign_name' => $campaign->name,
                ]);

            } catch (\Exception $e) {
                $this->error("Error activating campaign {$campaign->id}: {$e->getMessage()}");

                Log::error('Failed to activate scheduled campaign', [
                    'campaign_id' => $campaign->id,
                    'error' => $e->getMessage(),
                ]);

                $campaign->markAsFailed($e->getMessage());
            }
        }

        $this->info("Activated {$campaigns->count()} campaigns");

        return 0;
    }
}
