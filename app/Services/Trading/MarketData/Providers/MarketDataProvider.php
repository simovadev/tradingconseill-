<?php

namespace App\Services\Trading\MarketData\Providers;

use App\Services\Trading\MarketData\Candle;
use Carbon\CarbonInterface;

interface MarketDataProvider
{
    public function name(): string;

    /**
     * Indique si ce provider gère le symbole donné.
     */
    public function supports(string $symbol): bool;

    /**
     * Récupère les bougies entre 2 dates.
     *
     * @param  string  $symbol  Symbole tel que tapé par l'utilisateur (ex: XAUUSD, BTCUSD)
     * @param  string  $interval  Format harmonisé (M1, M5, M15, M30, H1, H4, D1)
     * @return Candle[]
     */
    public function fetch(string $symbol, string $interval, CarbonInterface $from, CarbonInterface $to): array;
}
