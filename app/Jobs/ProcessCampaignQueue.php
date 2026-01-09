<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\EmailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ProcessCampaignQueue
 *
 * Job para procesar la cola de una campaña específica.
 */
class ProcessCampaignQueue implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 300;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Campaign $campaign,
        public int $batchSize = 50
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $campaign = $this->campaign->fresh();

        // Verificar estado de la campaña
        if ($campaign->status !== Campaign::STATUS_SENDING) {
            Log::info('Campaign not in sending state, skipping', [
                'campaign_id' => $campaign->id,
                'status' => $campaign->status,
            ]);
            return;
        }

        // Obtener items pendientes
        $pendingItems = EmailQueue::whereHas('recipient', function ($q) use ($campaign) {
            $q->where('campaign_id', $campaign->id);
        })
            ->canProcess()
            ->byPriority()
            ->limit($this->batchSize)
            ->get();

        if ($pendingItems->isEmpty()) {
            // Verificar si la campaña ha terminado
            $remainingItems = EmailQueue::whereHas('recipient', function ($q) use ($campaign) {
                $q->where('campaign_id', $campaign->id);
            })
                ->whereIn('status', [EmailQueue::STATUS_PENDING, EmailQueue::STATUS_PROCESSING])
                ->exists();

            if (!$remainingItems) {
                $campaign->markAsFinished();
                $campaign->addToProcessingLog('Campaign completed');
            }

            return;
        }

        // Despachar jobs individuales para cada item
        foreach ($pendingItems as $item) {
            ProcessEmailQueue::dispatch($item);
        }

        // Re-despachar este job para continuar procesando
        if ($pendingItems->count() >= $this->batchSize) {
            self::dispatch($campaign, $this->batchSize)
                ->delay(now()->addSeconds(5));
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessCampaignQueue job failed', [
            'campaign_id' => $this->campaign->id,
            'error' => $exception->getMessage(),
        ]);

        $this->campaign->addToProcessingLog('Queue processing error: ' . $exception->getMessage(), 'error');
    }
}
