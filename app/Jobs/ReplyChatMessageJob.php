<?php

namespace App\Jobs;

use App\Models\TradeChatMessage;
use App\Services\Trading\ChatAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ReplyChatMessageJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(ChatAnalyzer $chat): void
    {
        $msg = TradeChatMessage::query()->with('trade')->findOrFail($this->messageId);
        $chat->reply($msg);
    }

    /**
     * Appelé si le job échoue ou est tué.
     * Garantit que le message ne reste pas bloqué en "analyzing".
     */
    public function failed(?Throwable $exception): void
    {
        $msg = TradeChatMessage::query()->find($this->messageId);
        if (! $msg) {
            return;
        }

        if (\in_array($msg->status, ['pending', 'analyzing'], true)) {
            $msg->update([
                'status' => 'failed',
                'error_message' => $exception
                    ? 'Job interrompu : '.$exception->getMessage()
                    : 'Job interrompu (worker arrêté ou timeout)',
            ]);
        }
    }
}
