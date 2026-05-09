<?php

namespace App\Services\Trading\MarketData\Providers;

use App\Services\Trading\MarketData\Candle;
use App\Services\Trading\MarketData\SymbolMapper;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

class BinanceProvider implements MarketDataProvider
{
    private const BASE_URL = 'https://api.binance.com/api/v3';

    private const INTERVAL_MAP = [
        'M1' => '1m',
        'M3' => '3m',
        'M5' => '5m',
        'M15' => '15m',
        'M30' => '30m',
        'H1' => '1h',
        'H2' => '2h',
        'H4' => '4h',
        'H6' => '6h',
        'D1' => '1d',
        'W1' => '1w',
    ];

    public function name(): string
    {
        return 'binance';
    }

    public function supports(string $symbol): bool
    {
        return SymbolMapper::classOf($symbol) === 'crypto';
    }

    public function fetch(string $symbol, string $interval, CarbonInterface $from, CarbonInterface $to): array
    {
        $binanceSymbol = SymbolMapper::toBinance($symbol);
        $binanceInterval = self::INTERVAL_MAP[strtoupper($interval)] ?? '1m';

        $candles = [];
        $currentFrom = $from->copy();

        while ($currentFrom->lt($to)) {
            $response = Http::timeout(15)
                ->retry(2, 500, throw: false)
                ->get(self::BASE_URL.'/klines', [
                    'symbol' => $binanceSymbol,
                    'interval' => $binanceInterval,
                    'startTime' => $currentFrom->copy()->getTimestampMs(),
                    'endTime' => $to->copy()->getTimestampMs(),
                    'limit' => 1000,
                ]);

            if (! $response->successful()) {
                break;
            }

            $data = $response->json();
            if (! \is_array($data) || empty($data)) {
                break;
            }

            foreach ($data as $row) {
                $candles[] = new Candle(
                    time: Carbon::createFromTimestampMs((int) $row[0]),
                    open: (float) $row[1],
                    high: (float) $row[2],
                    low: (float) $row[3],
                    close: (float) $row[4],
                    volume: (float) $row[5],
                );
            }

            $lastClose = (int) end($data)[6];
            $newFrom = Carbon::createFromTimestampMs($lastClose + 1);

            if ($newFrom->lte($currentFrom) || \count($data) < 1000) {
                break;
            }
            $currentFrom = $newFrom;

            if (\count($candles) > 5000) {
                break;
            }
        }

        return $candles;
    }
}
