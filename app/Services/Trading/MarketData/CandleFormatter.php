<?php

namespace App\Services\Trading\MarketData;

class CandleFormatter
{
    /**
     * Formate les bougies en bloc compact pour le prompt LLM.
     *
     * @param  Candle[]  $candles
     */
    public function compact(array $candles, string $symbol, string $interval, int $maxCandles = 200): string
    {
        if (empty($candles)) {
            return "(aucune bougie disponible pour cette période)";
        }

        $precision = SymbolMapper::pricePrecision($symbol);

        // Si on dépasse maxCandles, on échantillonne pour garder une vue d'ensemble
        $sampled = $this->sample($candles, $maxCandles);

        $first = $candles[0];
        $last = $candles[\count($candles) - 1];

        $stats = $this->buildStats($candles, $precision);

        $header = "## Bougies {$interval} ({$symbol})\n";
        $header .= "Période : {$first->time->format('Y-m-d H:i')} → {$last->time->format('Y-m-d H:i')}\n";
        $header .= "Total : ".\count($candles)." bougies (".\count($sampled)." affichées)\n";
        $header .= $stats."\n\n";

        $lines = [];
        $currentDate = null;
        foreach ($sampled as $c) {
            $d = $c->time->format('Y-m-d');
            if ($d !== $currentDate) {
                $lines[] = "--- {$d} ---";
                $currentDate = $d;
            }
            $lines[] = $c->toCompact($precision);
        }

        return $header.implode("\n", $lines);
    }

    /**
     * @param  Candle[]  $candles
     * @return Candle[]
     */
    private function sample(array $candles, int $max): array
    {
        $count = \count($candles);
        if ($count <= $max) {
            return $candles;
        }

        $step = (int) ceil($count / $max);
        $sampled = [];
        for ($i = 0; $i < $count; $i += $step) {
            $sampled[] = $candles[$i];
        }
        if (end($sampled) !== end($candles)) {
            $sampled[] = $candles[$count - 1];
        }

        return $sampled;
    }

    /**
     * @param  Candle[]  $candles
     */
    private function buildStats(array $candles, int $precision): string
    {
        $first = $candles[0];
        $last = $candles[\count($candles) - 1];

        $highs = array_map(fn (Candle $c) => $c->high, $candles);
        $lows = array_map(fn (Candle $c) => $c->low, $candles);

        $periodHigh = max($highs);
        $periodLow = min($lows);
        $delta = $last->close - $first->open;
        $deltaPct = $first->open > 0 ? ($delta / $first->open) * 100 : 0;

        $f = fn ($v) => number_format($v, $precision, '.', '');

        return sprintf(
            "Open période: %s | Close période: %s | Δ: %s (%+.2f%%) | High: %s | Low: %s",
            $f($first->open),
            $f($last->close),
            $f($delta),
            $deltaPct,
            $f($periodHigh),
            $f($periodLow),
        );
    }
}
