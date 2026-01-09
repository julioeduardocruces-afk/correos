<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sender;
use Illuminate\Console\Command;

/**
 * ResetSenderDailyCounters
 *
 * Comando para resetear los contadores diarios de los senders.
 * Debe ejecutarse una vez al día a medianoche.
 */
class ResetSenderDailyCounters extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'senders:reset-daily-counters';

    /**
     * The console command description.
     */
    protected $description = 'Reset daily send counters for all senders';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Resetting daily counters for all senders...');

        $count = Sender::query()->update([
            'sent_today' => 0,
            'last_reset_sent_today_at' => now(),
        ]);

        $this->info("Reset counters for {$count} senders");

        return 0;
    }
}
