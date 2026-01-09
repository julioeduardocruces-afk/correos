<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\EmailQueue;
use App\Models\Sender;
use App\Jobs\ProcessEmailQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

/**
 * MasterCronCommand
 *
 * Comando maestro que ejecuta todas las tareas del sistema.
 * Debe ejecutarse cada minuto via cron:
 * * * * * * cd /path/to/correos && php artisan cron:master >> /dev/null 2>&1
 */
class MasterCronCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'cron:master
                            {--batch=100 : Number of emails to process per batch}
                            {--skip-cleanup : Skip cleanup tasks}
                            {--verbose-log : Enable verbose logging}';

    /**
     * The console command description.
     */
    protected $description = 'Master cron command that handles all scheduled tasks';

    protected int $emailsDispatched = 0;
    protected int $campaignsActivated = 0;
    protected int $sendersReset = 0;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $startTime = microtime(true);

        $this->info('╔══════════════════════════════════════════════════════════════╗');
        $this->info('║           CORREOS MASIVOS - CRON MASTER                      ║');
        $this->info('║           ' . now()->format('Y-m-d H:i:s') . '                              ║');
        $this->info('╚══════════════════════════════════════════════════════════════╝');
        $this->newLine();

        try {
            // 1. Resetear contadores diarios de senders (si es medianoche o primera ejecución del día)
            $this->resetDailyCountersIfNeeded();

            // 2. Activar campañas programadas
            $this->activateScheduledCampaigns();

            // 3. Liberar reservas colgadas
            $this->releaseStaleReservations();

            // 4. Procesar cola de emails
            $this->processEmailQueue();

            // 5. Actualizar estadísticas de campañas en progreso
            $this->updateCampaignStats();

            // 6. Finalizar campañas completadas
            $this->finishCompletedCampaigns();

            // 7. Limpieza (solo a las 3:00 AM del domingo)
            if (!$this->option('skip-cleanup')) {
                $this->cleanupIfScheduled();
            }

        } catch (\Exception $e) {
            $this->error('Error en cron master: ' . $e->getMessage());
            Log::error('Master cron failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return 1;
        }

        // Resumen final
        $duration = round((microtime(true) - $startTime) * 1000, 2);
        $this->printSummary($duration);

        return 0;
    }

    /**
     * Resetear contadores diarios si es necesario
     */
    protected function resetDailyCountersIfNeeded(): void
    {
        $this->info('📊 Verificando contadores diarios de senders...');

        $sendersToReset = Sender::where(function ($query) {
            $query->whereNull('last_reset_sent_today_at')
                  ->orWhereDate('last_reset_sent_today_at', '<', today());
        })->get();

        if ($sendersToReset->isEmpty()) {
            $this->line('   ✓ Todos los contadores están actualizados');
            return;
        }

        foreach ($sendersToReset as $sender) {
            $sender->update([
                'sent_today' => 0,
                'last_reset_sent_today_at' => now(),
            ]);
            $this->sendersReset++;
        }

        $this->info("   ✓ Reseteados {$this->sendersReset} contadores");
    }

    /**
     * Activar campañas programadas
     */
    protected function activateScheduledCampaigns(): void
    {
        $this->info('📅 Buscando campañas programadas...');

        $campaigns = Campaign::where('status', Campaign::STATUS_SCHEDULED)
            ->where('scheduled_at', '<=', now())
            ->get();

        if ($campaigns->isEmpty()) {
            $this->line('   ✓ No hay campañas para activar');
            return;
        }

        foreach ($campaigns as $campaign) {
            try {
                $campaign->startSending();
                $campaign->addToProcessingLog('Campaign activated by master cron');
                $this->campaignsActivated++;

                $this->info("   ✓ Activada: {$campaign->name} (ID: {$campaign->uuid})");

                Log::info('Campaign activated by master cron', [
                    'campaign_id' => $campaign->id,
                    'campaign_name' => $campaign->name,
                ]);

            } catch (\Exception $e) {
                $this->error("   ✗ Error activando campaña {$campaign->id}: {$e->getMessage()}");
                $campaign->markAsFailed($e->getMessage());
            }
        }

        $this->info("   ✓ Activadas {$this->campaignsActivated} campañas");
    }

    /**
     * Liberar reservas colgadas
     */
    protected function releaseStaleReservations(): void
    {
        $this->info('🔓 Liberando reservas colgadas...');

        $released = EmailQueue::where('status', EmailQueue::STATUS_RESERVED)
            ->where('reserved_at', '<', now()->subMinutes(30))
            ->update([
                'status' => EmailQueue::STATUS_PENDING,
                'reserved_by' => null,
                'reserved_at' => null,
            ]);

        if ($released > 0) {
            $this->info("   ✓ Liberadas {$released} reservas colgadas");
        } else {
            $this->line('   ✓ No hay reservas colgadas');
        }
    }

    /**
     * Procesar cola de emails
     */
    protected function processEmailQueue(): void
    {
        $this->info('📧 Procesando cola de emails...');

        $batchSize = (int) $this->option('batch');

        // Obtener senders activos y verificados
        $senders = Sender::active()->verified()->get();

        if ($senders->isEmpty()) {
            $this->warn('   ⚠ No hay senders activos');
            return;
        }

        foreach ($senders as $sender) {
            // Verificar límites
            if (!$sender->canSendToday()) {
                if ($this->option('verbose-log')) {
                    $this->line("   - Sender {$sender->email}: límite diario alcanzado");
                }
                continue;
            }

            // Calcular cuántos puede enviar
            $remainingToday = $sender->remainingToday();
            $rateLimit = $sender->rate_limit_per_minute;
            $itemsToProcess = min($batchSize, $remainingToday, $rateLimit);

            if ($itemsToProcess <= 0) {
                continue;
            }

            // Obtener items pendientes
            $items = EmailQueue::where('status', EmailQueue::STATUS_PENDING)
                ->where('sender_id', $sender->id)
                ->where('available_at', '<=', now())
                ->whereColumn('attempts', '<', 'max_attempts')
                ->orderBy('priority', 'asc')
                ->orderBy('scheduled_at', 'asc')
                ->limit($itemsToProcess)
                ->get();

            if ($items->isEmpty()) {
                continue;
            }

            $this->line("   → Sender {$sender->email}: procesando {$items->count()} emails");

            foreach ($items as $item) {
                // Despachar job
                ProcessEmailQueue::dispatch($item);
                $this->emailsDispatched++;
            }
        }

        if ($this->emailsDispatched > 0) {
            $this->info("   ✓ Despachados {$this->emailsDispatched} emails a la cola de jobs");
        } else {
            $this->line('   ✓ No hay emails pendientes para procesar');
        }
    }

    /**
     * Actualizar estadísticas de campañas en progreso
     */
    protected function updateCampaignStats(): void
    {
        $this->info('📈 Actualizando estadísticas de campañas...');

        $campaigns = Campaign::where('status', Campaign::STATUS_SENDING)->get();

        if ($campaigns->isEmpty()) {
            $this->line('   ✓ No hay campañas en progreso');
            return;
        }

        foreach ($campaigns as $campaign) {
            $campaign->refreshStats();

            if ($this->option('verbose-log')) {
                $progress = $campaign->getProgressPercentage();
                $this->line("   - {$campaign->name}: {$progress}% completado");
            }
        }

        $this->info("   ✓ Actualizadas {$campaigns->count()} campañas");
    }

    /**
     * Finalizar campañas que ya no tienen items pendientes
     */
    protected function finishCompletedCampaigns(): void
    {
        $this->info('🏁 Verificando campañas completadas...');

        $campaigns = Campaign::where('status', Campaign::STATUS_SENDING)->get();
        $finished = 0;

        foreach ($campaigns as $campaign) {
            // Verificar si quedan items pendientes
            $pendingCount = EmailQueue::whereHas('recipient', function ($q) use ($campaign) {
                $q->where('campaign_id', $campaign->id);
            })
                ->whereIn('status', [
                    EmailQueue::STATUS_PENDING,
                    EmailQueue::STATUS_RESERVED,
                    EmailQueue::STATUS_PROCESSING,
                ])
                ->count();

            if ($pendingCount === 0) {
                $campaign->markAsFinished();
                $campaign->addToProcessingLog('Campaign completed by master cron');
                $finished++;

                $this->info("   ✓ Finalizada: {$campaign->name}");

                Log::info('Campaign finished by master cron', [
                    'campaign_id' => $campaign->id,
                    'campaign_name' => $campaign->name,
                    'sent_count' => $campaign->sent_count,
                    'failed_count' => $campaign->failed_count,
                ]);
            }
        }

        if ($finished === 0) {
            $this->line('   ✓ No hay campañas para finalizar');
        }
    }

    /**
     * Ejecutar limpieza si está programada (domingo a las 3:00 AM)
     */
    protected function cleanupIfScheduled(): void
    {
        $now = now();

        // Solo ejecutar los domingos entre 3:00 y 3:01 AM
        if ($now->dayOfWeek !== Carbon::SUNDAY || $now->hour !== 3 || $now->minute !== 0) {
            return;
        }

        $this->info('🧹 Ejecutando limpieza semanal...');

        $daysToKeep = 90;
        $cutoffDate = now()->subDays($daysToKeep);

        // Limpiar activity logs
        $activityLogsDeleted = \App\Models\ActivityLog::where('created_at', '<', $cutoffDate)->delete();

        // Limpiar email events
        $emailEventsDeleted = \App\Models\EmailEvent::where('occurred_at', '<', $cutoffDate)->delete();

        // Limpiar import logs completados
        $importLogsDeleted = \App\Models\ImportLog::where('created_at', '<', $cutoffDate)
            ->whereIn('status', ['completed', 'completed_with_errors', 'failed', 'cancelled'])
            ->delete();

        // Limpiar archivos temporales
        $tempFilesDeleted = 0;
        $tempFiles = \Illuminate\Support\Facades\Storage::disk('local')->files('temp');
        foreach ($tempFiles as $file) {
            $lastModified = \Illuminate\Support\Facades\Storage::disk('local')->lastModified($file);
            if ($lastModified < $cutoffDate->timestamp) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($file);
                $tempFilesDeleted++;
            }
        }

        $this->info("   ✓ Limpieza completada:");
        $this->line("     - Activity logs: {$activityLogsDeleted}");
        $this->line("     - Email events: {$emailEventsDeleted}");
        $this->line("     - Import logs: {$importLogsDeleted}");
        $this->line("     - Temp files: {$tempFilesDeleted}");

        Log::info('Weekly cleanup completed by master cron', [
            'activity_logs' => $activityLogsDeleted,
            'email_events' => $emailEventsDeleted,
            'import_logs' => $importLogsDeleted,
            'temp_files' => $tempFilesDeleted,
        ]);
    }

    /**
     * Imprimir resumen final
     */
    protected function printSummary(float $duration): void
    {
        $this->newLine();
        $this->info('╔══════════════════════════════════════════════════════════════╗');
        $this->info('║                      RESUMEN                                 ║');
        $this->info('╠══════════════════════════════════════════════════════════════╣');
        $this->info("║  Campañas activadas:     {$this->padNumber($this->campaignsActivated)}                            ║");
        $this->info("║  Emails despachados:     {$this->padNumber($this->emailsDispatched)}                            ║");
        $this->info("║  Senders reseteados:     {$this->padNumber($this->sendersReset)}                            ║");
        $this->info("║  Tiempo de ejecución:    {$this->padNumber($duration, 'ms')}                          ║");
        $this->info('╚══════════════════════════════════════════════════════════════╝');
    }

    /**
     * Formatear número para el resumen
     */
    protected function padNumber($number, string $suffix = ''): string
    {
        return str_pad($number . $suffix, 6, ' ', STR_PAD_LEFT);
    }
}
