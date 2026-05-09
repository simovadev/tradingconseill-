<?php

namespace App\Console\Commands;

use App\Models\TradeChatMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trading:cleanup-stuck {--minutes=5}')]
#[Description('Marque comme failed tout message chat bloqué en pending/analyzing depuis plus de N minutes (défaut 5)')]
class CleanupStuckChatMessages extends Command
{
    public function handle(): int
    {
        $minutes = (int) $this->option('minutes');
        $threshold = now()->subMinutes($minutes);

        $stuck = TradeChatMessage::query()
            ->whereIn('status', ['pending', 'analyzing'])
            ->where('updated_at', '<', $threshold)
            ->get();

        if ($stuck->isEmpty()) {
            $this->info('Aucun message bloqué (>'.$minutes.' min).');

            return self::SUCCESS;
        }

        foreach ($stuck as $msg) {
            $msg->update([
                'status' => 'failed',
                'error_message' => 'Job interrompu (cleanup auto, bloqué >'.$minutes.' min)',
            ]);
            $this->line("  Marqué failed : message #{$msg->id} (trade {$msg->trade_id}, créé {$msg->created_at->diffForHumans()})");
        }

        $this->info("✓ {$stuck->count()} message(s) débloqué(s).");

        return self::SUCCESS;
    }
}
