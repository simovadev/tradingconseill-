<?php

namespace App\Services\Trading;

use App\Models\Trade;
use App\Models\TradeExample;

class ExamplePromoter
{
    /**
     * Promeut un trade comme exemple actif si :
     * - winner avec verdict GO/CAUTION → exemple "valid"
     * - loser exécuté avec verdict GO/CAUTION → exemple "invalid" (faux positif IA)
     * Sinon n'agit pas.
     */
    public function maybePromote(Trade $trade): ?TradeExample
    {
        if (! $trade->result || ! $trade->verdict) {
            return null;
        }

        if ($trade->execution_status !== 'executed') {
            return null;
        }

        // Déjà promu ?
        $existing = TradeExample::query()
            ->where('source_trade_id', $trade->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $category = match (true) {
            $trade->result === 'win' && \in_array($trade->verdict, ['go', 'caution'], true) => 'valid',
            $trade->result === 'loss' && \in_array($trade->verdict, ['go', 'caution'], true) => 'invalid',
            default => null,
        };

        if ($category === null) {
            return null;
        }

        $title = match ($category) {
            'valid' => "Trade gagnant — {$trade->instrument} {$trade->direction}",
            'invalid' => "Faux positif IA — {$trade->instrument} {$trade->direction}",
        };

        $annotation = $this->buildAnnotation($trade, $category);

        return TradeExample::query()->create([
            'slug' => 'auto-trade-'.$trade->id,
            'category' => $category,
            'title' => $title,
            'annotation' => $annotation,
            'image_paths' => $trade->screenshots->pluck('processed_path')->all(),
            'is_seed' => false,
            'source_trade_id' => $trade->id,
            'active' => true,
        ]);
    }

    private function buildAnnotation(Trade $trade, string $category): string
    {
        $verdictText = strtoupper($trade->verdict ?? '?');
        $probText = strtoupper($trade->probability_label ?? '?');
        $resultText = strtoupper($trade->result ?? '?');

        $header = $category === 'valid'
            ? "EXEMPLE AUTO-PROMU — Trade GAGNANT confirmé\n\n"
            : "EXEMPLE AUTO-PROMU — Faux positif IA (verdict GO mais perdu)\n\n";

        return $header
            ."Verdict initial IA : {$verdictText} ({$probText}, {$trade->consensus_score}/100)\n"
            ."Direction : {$trade->direction}\n"
            ."Instrument : {$trade->instrument}\n"
            ."RR théorique : ".($trade->risk_reward ?? 'n/a')."\n"
            ."Résultat réel : {$resultText}\n\n"
            ."Analyse écrite par le trader :\n{$trade->user_analysis}\n\n"
            .($trade->final_recommendation ? "Recommandation initiale : {$trade->final_recommendation}\n" : '')
            .($trade->post_trade_notes ? "Notes post-trade : {$trade->post_trade_notes}\n" : '');
    }
}
