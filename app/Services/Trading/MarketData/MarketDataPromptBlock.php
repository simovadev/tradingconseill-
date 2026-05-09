<?php

namespace App\Services\Trading\MarketData;

use App\Models\Trade;

class MarketDataPromptBlock
{
    public function __construct(
        private readonly MarketDataFetcher $fetcher,
        private readonly CandleFormatter $formatter,
    ) {}

    /**
     * Génère un bloc texte avec les bougies multi-timeframe pour un trade.
     * Retourne une chaîne vide si aucun fetch n'a été demandé.
     */
    public function buildForTrade(Trade $trade, int $maxCandlesPerTf = 150): string
    {
        $intervals = $trade->market_data_intervals ?? [];

        if (! $trade->market_data_from || ! $trade->market_data_to || empty($intervals)) {
            return '';
        }

        // Tri top-down (HTF → LTF)
        $tfOrder = ['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'];
        usort($intervals, fn ($a, $b) => array_search($a, $tfOrder, true) <=> array_search($b, $tfOrder, true));

        $sections = [];
        $counts = [];

        foreach ($intervals as $tf) {
            $candles = $this->fetcher->fetch(
                (string) $trade->instrument,
                $tf,
                $trade->market_data_from,
                $trade->market_data_to,
            );

            $counts[$tf] = \count($candles);

            if (empty($candles)) {
                $sections[] = "## Bougies {$tf} ({$trade->instrument})\n(récupération impossible)\n";

                continue;
            }

            $sections[] = $this->formatter->compact(
                $candles,
                (string) $trade->instrument,
                $tf,
                $maxCandlesPerTf,
            );
        }

        $trade->update(['market_data_counts' => $counts]);

        if (empty($sections)) {
            return '';
        }

        $body = implode("\n\n---\n\n", $sections);

        return "\n# Données de marché (OHLCV brutes multi-timeframe)\n\n".
            "En complément des screenshots, voici les bougies réelles fetchées via API.\n".
            "Analyse-les **top-down** : du plus grand timeframe au plus petit.\n".
            "Utilise ces données pour vérifier les prix EXACTS, calculer les vrais pips/points,\n".
            "et confirmer ce que tu vois sur les screenshots.\n\n".
            "{$body}\n";
    }
}
