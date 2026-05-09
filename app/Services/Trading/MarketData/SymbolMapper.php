<?php

namespace App\Services\Trading\MarketData;

class SymbolMapper
{
    /**
     * Détecte la classe d'actif à partir du symbole tel que tapé par l'utilisateur.
     */
    public static function classOf(string $symbol): string
    {
        $s = strtoupper(trim($symbol));

        // Crypto majeures
        $cryptos = ['BTC', 'ETH', 'SOL', 'XRP', 'ADA', 'DOT', 'AVAX', 'MATIC', 'LINK', 'BNB', 'DOGE', 'LTC', 'ATOM', 'NEAR', 'ARB', 'OP'];
        foreach ($cryptos as $c) {
            if (str_starts_with($s, $c.'USD') || str_starts_with($s, $c.'USDT') || str_starts_with($s, $c.'/USD')) {
                return 'crypto';
            }
        }

        // Métaux
        if (str_contains($s, 'XAU') || str_contains($s, 'XAG') || str_contains($s, 'GOLD') || str_contains($s, 'SILVER')) {
            return 'metal';
        }

        // Indices
        $indices = ['NAS100', 'NDX', 'NQ', 'SPX', 'SP500', 'US500', 'DJI', 'US30', 'DAX', 'GER40', 'FTSE', 'UK100', 'CAC', 'NIKKEI', 'JP225', 'HSI'];
        foreach ($indices as $i) {
            if (str_contains($s, $i)) {
                return 'index';
            }
        }

        // Forex (paires majeures)
        $forex = ['EURUSD', 'GBPUSD', 'USDJPY', 'AUDUSD', 'NZDUSD', 'USDCHF', 'USDCAD', 'EURGBP', 'EURJPY'];
        if (\in_array($s, $forex, true) || (\strlen($s) === 6 && ctype_alpha($s))) {
            return 'forex';
        }

        return 'unknown';
    }

    /**
     * Convertit un symbole utilisateur vers le format Binance (crypto uniquement).
     * BTCUSD → BTCUSDT
     */
    public static function toBinance(string $symbol): string
    {
        $s = strtoupper(str_replace(['/', '-', ' '], '', trim($symbol)));

        // Si finit par USD sans T, ajoute le T
        if (str_ends_with($s, 'USD') && ! str_ends_with($s, 'USDT')) {
            return $s.'T';
        }

        return $s;
    }

    /**
     * Convertit un symbole utilisateur vers le format Twelve Data.
     * XAUUSD → XAU/USD, NAS100 → NDX, BTCUSD → BTC/USD
     */
    public static function toTwelveData(string $symbol): string
    {
        $s = strtoupper(str_replace([' ', '-'], '', trim($symbol)));

        // Mappings explicites pour les indices (Twelve Data utilise les tickers)
        $indexMap = [
            'NAS100' => 'NDX', 'NQ' => 'NDX',
            'SPX' => 'SPX', 'SP500' => 'SPX', 'US500' => 'SPX',
            'US30' => 'DJI', 'DJI' => 'DJI',
            'DAX' => 'DAX', 'GER40' => 'DAX',
            'FTSE' => 'FTSE', 'UK100' => 'FTSE',
            'CAC' => 'CAC',
            'JP225' => 'NIKKEI', 'NIKKEI' => 'NIKKEI',
        ];
        if (isset($indexMap[$s])) {
            return $indexMap[$s];
        }

        // Métaux : XAUUSD → XAU/USD
        if (str_starts_with($s, 'XAU') && ! str_contains($s, '/')) {
            return 'XAU/USD';
        }
        if (str_starts_with($s, 'XAG') && ! str_contains($s, '/')) {
            return 'XAG/USD';
        }

        // Crypto : BTCUSD → BTC/USD, BTCUSDT → BTC/USD
        $cryptos = ['BTC', 'ETH', 'SOL', 'XRP', 'ADA', 'DOT', 'AVAX', 'MATIC', 'LINK', 'BNB', 'DOGE', 'LTC', 'ATOM', 'NEAR', 'ARB', 'OP'];
        foreach ($cryptos as $c) {
            if (str_starts_with($s, $c)) {
                $rest = substr($s, \strlen($c));
                if (str_ends_with($rest, 'USDT')) {
                    $rest = 'USD';
                }

                return $c.'/'.$rest;
            }
        }

        // Forex 6 lettres : EURUSD → EUR/USD
        if (\strlen($s) === 6 && ctype_alpha($s) && ! str_contains($s, '/')) {
            return substr($s, 0, 3).'/'.substr($s, 3);
        }

        return $s;
    }

    /**
     * Précision décimale conseillée pour formater les prix selon l'instrument.
     */
    public static function pricePrecision(string $symbol): int
    {
        $class = self::classOf($symbol);

        return match ($class) {
            'crypto' => 2,
            'metal' => 2,
            'index' => 2,
            'forex' => str_contains(strtoupper($symbol), 'JPY') ? 3 : 5,
            default => 5,
        };
    }
}
