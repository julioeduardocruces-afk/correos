<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EmailQueue;
use App\Models\Sender;
use App\Jobs\ProcessEmailQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ProcessEmailQueueCommand
 *
 * Comando de consola para procesar la cola de correos.
 * Debe ejecutarse como cron cada minuto.
 */
class ProcessEmailQueueCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'email:process-queue
                            {--batch=100 : Number of emails to process per batch}
                            {--sender= : Process only for specific sender ID}';

    /**
     * The console command description.
     */
    protected $description = 'Process the email queue and send pending emails';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $batchSize = (int) $this->option('batch');
        $senderId = $this->option('sender');

        $this->info('Starting email queue processing...');

        // Liberar reservas colgadas
        $released = EmailQueue::releaseStaleReservations();
        if ($released > 0) {
            $this->info("Released {$released} stale reservations");
        }

        // Obtener senders activos
        $sendersQuery = Sender::active()->verified();
        if ($senderId) {
            $sendersQuery->where('id', $senderId);
        }

        $senders = $sendersQuery->get();

        if ($senders->isEmpty()) {
            $this->warn('No active senders found');
            return 0;
        }

        $totalProcessed = 0;

        foreach ($senders as $sender) {
            // Verificar si el sender puede enviar
            $sender->checkAndResetDailyCounter();

            if (!$sender->canSendToday()) {
                $this->warn("Sender {$sender->email} has reached daily limit");
                continue;
            }

            // Calcular cuántos correos puede enviar este sender
            $remainingToday = $sender->remainingToday();
            $itemsToProcess = min($batchSize, $remainingToday, $sender->rate_limit_per_minute);

            // Obtener items pendientes para este sender
            $items = EmailQueue::canProcess()
                ->forSender($sender->id)
                ->byPriority()
                ->limit($itemsToProcess)
                ->get();

            if ($items->isEmpty()) {
                continue;
            }

            $this->info("Processing {$items->count()} emails for sender: {$sender->email}");

            foreach ($items as $item) {
                // Despachar job
                ProcessEmailQueue::dispatch($item);
                $totalProcessed++;
            }
        }

        $this->info("Dispatched {$totalProcessed} email jobs");

        return 0;
    }
}
