<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EmailEvent;
use App\Models\ImportLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * CleanupOldData
 *
 * Comando para limpiar datos antiguos del sistema.
 * Debe ejecutarse diariamente o semanalmente.
 */
class CleanupOldData extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'system:cleanup
                            {--days=90 : Days to keep data}
                            {--dry-run : Preview without deleting}';

    /**
     * The console command description.
     */
    protected $description = 'Clean up old logs, events, and temporary files';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $dryRun = $this->option('dry-run');
        $cutoffDate = now()->subDays($days);

        $this->info("Cleaning up data older than {$days} days (before {$cutoffDate})");

        if ($dryRun) {
            $this->warn('DRY RUN - No data will be deleted');
        }

        // Limpiar activity logs
        $activityLogsCount = ActivityLog::where('created_at', '<', $cutoffDate)->count();
        $this->info("Activity logs to delete: {$activityLogsCount}");

        if (!$dryRun && $activityLogsCount > 0) {
            ActivityLog::where('created_at', '<', $cutoffDate)->delete();
        }

        // Limpiar email events
        $emailEventsCount = EmailEvent::where('occurred_at', '<', $cutoffDate)->count();
        $this->info("Email events to delete: {$emailEventsCount}");

        if (!$dryRun && $emailEventsCount > 0) {
            EmailEvent::where('occurred_at', '<', $cutoffDate)->delete();
        }

        // Limpiar import logs completados
        $importLogsCount = ImportLog::where('created_at', '<', $cutoffDate)
            ->whereIn('status', ['completed', 'completed_with_errors', 'failed', 'cancelled'])
            ->count();
        $this->info("Import logs to delete: {$importLogsCount}");

        if (!$dryRun && $importLogsCount > 0) {
            ImportLog::where('created_at', '<', $cutoffDate)
                ->whereIn('status', ['completed', 'completed_with_errors', 'failed', 'cancelled'])
                ->delete();
        }

        // Limpiar archivos temporales
        $tempFiles = Storage::disk('local')->files('temp');
        $oldTempFilesCount = 0;

        foreach ($tempFiles as $file) {
            $lastModified = Storage::disk('local')->lastModified($file);
            if ($lastModified < $cutoffDate->timestamp) {
                $oldTempFilesCount++;
                if (!$dryRun) {
                    Storage::disk('local')->delete($file);
                }
            }
        }

        $this->info("Temporary files to delete: {$oldTempFilesCount}");

        // Resumen
        $this->newLine();
        $this->info('Cleanup summary:');
        $this->table(
            ['Type', 'Count'],
            [
                ['Activity Logs', $activityLogsCount],
                ['Email Events', $emailEventsCount],
                ['Import Logs', $importLogsCount],
                ['Temp Files', $oldTempFilesCount],
            ]
        );

        if ($dryRun) {
            $this->warn('Run without --dry-run to actually delete data');
        } else {
            $this->info('Cleanup completed');
        }

        return 0;
    }
}
