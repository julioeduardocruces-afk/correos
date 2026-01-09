<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\EmailQueue;
use App\Models\Sender;
use App\Services\EmailSendingService;
use App\Exceptions\EmailSendingException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ProcessEmailQueue
 *
 * Job para procesar la cola de envío de correos.
 */
class ProcessEmailQueue implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public EmailQueue $queueItem
    ) {}

    /**
     * Execute the job.
     */
    public function handle(EmailSendingService $emailSendingService): void
    {
        $queueItem = $this->queueItem;
        $recipient = $queueItem->recipient;
        $sender = $queueItem->sender;

        if (!$recipient || !$sender) {
            $queueItem->markAsFailed('Missing recipient or sender');
            return;
        }

        // Verificar que la campaña no esté pausada o cancelada
        $campaign = $recipient->campaign;
        if (!in_array($campaign->status, ['sending'])) {
            $queueItem->cancel();
            return;
        }

        // Verificar límites del sender
        if (!$sender->canSendNow()) {
            // Re-encolar para después
            $queueItem->markAsFailed('Rate limit - will retry');
            return;
        }

        try {
            $queueItem->markAsProcessing();

            // Enviar el correo
            $emailSendingService->sendForRecipient($recipient, $sender);

            $queueItem->markAsDone('Email sent successfully');

        } catch (EmailSendingException $e) {
            Log::error('Email sending failed', [
                'queue_id' => $queueItem->id,
                'recipient_id' => $recipient->id,
                'error_code' => $e->getErrorCode(),
                'error_message' => $e->getMessage(),
            ]);

            $queueItem->markAsFailed($e->getMessage());

        } catch (\Exception $e) {
            Log::error('Unexpected email sending error', [
                'queue_id' => $queueItem->id,
                'error' => $e->getMessage(),
            ]);

            $queueItem->markAsFailed($e->getMessage());
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessEmailQueue job failed', [
            'queue_id' => $this->queueItem->id,
            'error' => $exception->getMessage(),
        ]);

        $this->queueItem->markAsFailed($exception->getMessage());
    }
}
