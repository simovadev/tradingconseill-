<?php

namespace App\Console\Commands;

use App\Models\TradeChatMessage;
use App\Models\TradeFollowup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trading:migrate-followups-to-chat')]
#[Description('Convertit les anciens followups en messages de chat (1 user + 1 assistant par followup)')]
class MigrateFollowupsToChat extends Command
{
    public function handle(): int
    {
        $followups = TradeFollowup::query()->orderBy('id')->get();
        $created = 0;

        foreach ($followups as $f) {
            // Skip si déjà migré
            $existing = TradeChatMessage::query()
                ->where('trade_id', $f->trade_id)
                ->where('created_at', $f->created_at)
                ->where('role', 'user')
                ->exists();

            if ($existing) {
                continue;
            }

            // 1. Message user (la note)
            TradeChatMessage::query()->create([
                'trade_id' => $f->trade_id,
                'role' => 'user',
                'content' => $f->user_note ?: '(suivi sans note)',
                'attachment_paths' => $f->screenshot_paths,
                'market_data_from' => $f->market_data_from,
                'market_data_to' => $f->market_data_to,
                'market_data_intervals' => $f->market_data_intervals,
                'market_data_counts' => $f->market_data_counts,
                'status' => 'completed',
                'created_at' => $f->created_at,
                'updated_at' => $f->created_at,
            ]);

            // 2. Réponse IA si elle existait
            if ($f->status === 'completed' && $f->summary) {
                TradeChatMessage::query()->create([
                    'trade_id' => $f->trade_id,
                    'role' => 'assistant',
                    'content' => $f->summary.($f->recommendation_reason ? "\n\n".$f->recommendation_reason : ''),
                    'mode' => $f->mode,
                    'recommendation' => $f->recommendation,
                    'structured_data' => $f->ai_analysis,
                    'status' => 'completed',
                    'input_tokens' => $f->input_tokens,
                    'output_tokens' => $f->output_tokens,
                    'latency_ms' => $f->latency_ms,
                    'created_at' => $f->analyzed_at ?? $f->updated_at,
                    'updated_at' => $f->updated_at,
                ]);
            }

            $created++;
        }

        $this->info("✓ {$created} followup(s) migré(s) vers le chat.");

        return self::SUCCESS;
    }
}
