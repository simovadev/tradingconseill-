<?php

namespace App\Services\Trading\MarketData\Providers;

use App\Services\Trading\MarketData\Candle;
use App\Services\Trading\MarketData\SymbolMapper;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TwelveDataProvider implements MarketDataProvider
{
    private const BASE_URL = 'https://api.twelvedata.com';

    private const INTERVAL_MAP = [
        'M1' => '1min',
        'M5' => '5min',
        'M15' => '15min',
        'M30' => '30min',
        'H1' => '1h',
        'H2' => '2h',
        'H4' => '4h',
        'D1' => '1day',
        'W1' => '1week',
    ];

    public function name(): string
    {
        return 'twelvedata';
    }

    public function supports(string $symbol): bool
    {
        if (! $this->apiKey()) {
            return false;
        }

        $class = SymbolMapper::classOf($symbol);

        return \in_array($class, ['metal', 'index', 'forex', 'crypto'], true);
    }

    public function fetch(string $symbol, string $interval, CarbonInterface $from, CarbonInterface $to): array
    {
        $apiKey = $this->apiKey();
        if (! $apiKey) {
            return [];
        }

        $tdSymbol = SymbolMapper::toTwelveData($symbol);
        $tdInterval = self::INTERVAL_MAP[strtoupper($interval)] ?? '1min';

        $response = Http::timeout(20)
            ->retry(2, 500, throw: false)
            ->get(self::BASE_URL.'/time_series', [
                'symbol' => $tdSymbol,
                'interval' => $tdInterval,
                'start_date' => $from->format('Y-m-d H:i:s'),
                'end_date' => $to->format('Y-m-d H:i:s'),
                'apikey' => $apiKey,
                'format' => 'JSON',
                'order' => 'ASC',
                'outputsize' => 5000,
                'timezone' => 'UTC',
            ]);

        if (! $response->successful()) {
            Log::warning('TwelveData fetch failed', [
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 200),
                'symbol' => $tdSymbol,
            ]);

            return [];
        }

        $body = $response->json();

        if (isset($body['code']) || isset($body['status']) && $body['status'] === 'error') {
            Log::warning('TwelveData error', [
                'message' => $body['message'] ?? 'unknown',
                'symbol' => $tdSymbol,
            ]);

            return [];
        }

        $values = $body['values'] ?? [];
        if (! \is_array($values)) {
            return [];
        }

        $candles = [];
        foreach ($values as $row) {
            $candles[] = new Candle(
                time: Carbon::parse($row['datetime']),
                open: (float) $row['open'],
                high: (float) $row['high'],
                low: (float) $row['low'],
                close: (float) $row['close'],
                volume: isset($row['volume']) ? (float) $row['volume'] : null,
            );
        }

        return $candles;
    }

    private function apiKey(): ?string
    {
        $key = (string) config('services.twelve_data.key');

        return $key !== '' ? $key : null;
    }
}
